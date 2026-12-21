<?php

namespace App\Modules\Integrations\Actions;

use App\Models\User;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Data\ProviderDefinition;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Jobs\CheckConnectionHealth;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Connects an install-wide provider from the connect form: API keys or
 * settings (DES-0004 "Connections and client-owned OAuth apps"). OAuth and
 * per-user providers connect through their own flow, added with their
 * adapters.
 *
 * Only one open (not disconnected) install-wide connection per provider is
 * allowed; the check runs under a per-provider lock, because partial unique
 * indexes are not portable. Only the provider's own fields are stored:
 * secret fields encrypted in `credentials`, the others in `settings`.
 *
 * A provider with a health checker starts `pending` and is checked on the
 * `integrations` queue after commit; one without starts `active`. Audited
 * as `integrations.connection.connected`, naming the secret fields that were
 * set, never their values. The caller authorises
 * `integrations.connection.manage`.
 */
class ConnectProvider
{
    /**
     * Seconds to wait for another connect of the same provider to finish.
     */
    private const int LOCK_SECONDS = 10;

    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  User|null  $actor  The administrator; null for system work such as a pack
     * @param  array<string, mixed>  $settings  Non-secret field values
     * @param  Credentials  $credentials  Secret field values
     *
     * @throws ValidationException when the provider is unknown, connects through its own flow, misses a required field, is already connected or is being connected by someone else
     */
    public function handle(?User $actor, string $provider, string $label, array $settings, #[SensitiveParameter] Credentials $credentials): IntegrationConnection
    {
        $definition = $this->providers->get($provider);

        if ($definition === null) {
            throw ValidationException::withMessages(['provider' => __('There is no ":provider" integration.', ['provider' => $provider])]);
        }

        if (! $definition->connectsWithForm()) {
            throw ValidationException::withMessages(['provider' => __(':provider is connected through its own sign-in flow.', ['provider' => $definition->label])]);
        }

        $credentials = $credentials->only($definition->secretKeys());
        $settings = $definition->settingValues($settings);
        $this->assertRequiredFields($definition, $settings, $credentials);

        try {
            $connection = Cache::lock("integrations:connect:{$provider}", self::LOCK_SECONDS)
                ->block(self::LOCK_SECONDS, fn (): IntegrationConnection => DB::transaction(
                    fn (): IntegrationConnection => $this->store($actor, $definition, $label, $settings, $credentials),
                ));
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['provider' => __(':provider is being connected by someone else right now. Try again in a moment.', ['provider' => $definition->label])]);
        }

        if ($definition->checker !== null) {
            CheckConnectionHealth::dispatch($connection->id);
        }

        return $connection;
    }

    /**
     * @param  array<string, string>  $settings
     *
     * @throws ValidationException when the provider already has an open install-wide connection
     */
    private function store(?User $actor, ProviderDefinition $definition, string $label, array $settings, #[SensitiveParameter] Credentials $credentials): IntegrationConnection
    {
        $alreadyConnected = IntegrationConnection::query()
            ->where('provider', $definition->key)
            ->whereNull('user_id')
            ->where('status', '!=', ConnectionStatus::Disconnected)
            ->lockForUpdate()
            ->exists();

        if ($alreadyConnected) {
            throw ValidationException::withMessages(['provider' => __(':provider is already connected. Change or disconnect that connection first.', ['provider' => $definition->label])]);
        }

        $connection = new IntegrationConnection([
            'provider' => $definition->key,
            'label' => $label,
            'status' => $definition->checker === null ? ConnectionStatus::Active : ConnectionStatus::Pending,
            'settings' => $settings,
            'connected_by' => $actor?->id,
        ]);
        $connection->setCredentials($credentials);
        $connection->save();

        $this->recordAudit->handle(new AuditEntry(
            event: 'integrations.connection.connected',
            subject: $connection,
            subjectLabel: "{$definition->label}: {$label}",
            after: [
                'provider' => $definition->key,
                'label' => $label,
                'status' => $connection->status,
                'settings' => $settings,
            ],
            context: ['credential_fields_set' => $credentials->keys()],
            actorId: $actor?->id,
        ));

        return $connection;
    }

    /**
     * @param  array<string, string>  $settings
     *
     * @throws ValidationException
     */
    private function assertRequiredFields(ProviderDefinition $definition, array $settings, #[SensitiveParameter] Credentials $credentials): void
    {
        $missing = [];

        foreach ($definition->fields as $field) {
            $isSet = $field->secret ? $credentials->has($field->key) : array_key_exists($field->key, $settings);

            if ($field->required && ! $isSet) {
                $missing[($field->secret ? 'credentials.' : 'settings.').$field->key] = __('The :field field is required.', ['field' => mb_strtolower($field->label)]);
            }
        }

        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }
    }
}
