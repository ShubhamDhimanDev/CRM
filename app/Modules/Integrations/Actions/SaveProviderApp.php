<?php

namespace App\Modules\Integrations\Actions;

use App\Models\User;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Data\ProviderDefinition;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Jobs\CheckConnectionHealth;
use App\Modules\Integrations\Models\IntegrationApp;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Stores the client's own developer app at a provider (DES-0004 I2): plain
 * values such as the app id in `settings`, the rest encrypted. A secret left
 * out keeps its stored value.
 *
 * While the provider is connected, its required plain values cannot change:
 * they say which app it is, and the stored tokens belong to that app. A new
 * secret queues a health check. Audited as `integrations.app.updated` (plain
 * values) and `integrations.app.credentials_changed` (field names only). The
 * caller authorises `integrations.connection.manage`.
 */
class SaveProviderApp
{
    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  User|null  $actor  The administrator; null for system work
     * @param  array<string, mixed>  $settings  Plain field values; all are replaced
     * @param  Credentials  $changes  New secret values; fields left out keep their value
     *
     * @throws ValidationException when the provider needs no app, a required value is missing, or the app is in use
     */
    public function handle(?User $actor, string $provider, array $settings, #[SensitiveParameter] Credentials $changes): IntegrationApp
    {
        $definition = $this->providers->get($provider);
        $form = $definition?->appForm();

        if ($form === null) {
            throw ValidationException::withMessages(['provider' => __('There is no app to set up for ":provider".', ['provider' => $provider])]);
        }

        $isPerUser = $definition->perUser;

        return DB::transaction(function () use ($actor, $form, $isPerUser, $settings, $changes): IntegrationApp {
            $app = IntegrationApp::query()->where('provider', $form->key)->lockForUpdate()->first()
                ?? new IntegrationApp(['provider' => $form->key]);
            $secrets = $app->secrets()->merge($changes->only($form->secretKeys()));
            $changedSecrets = $app->secrets()->changedKeys($secrets);
            $settings = $form->settingValues($settings);
            $before = $app->settings ?? [];
            $settingsChanged = ! $app->exists || ! $app->hasSettings($settings);

            $this->assertComplete($form, $settings, $secrets);

            $connection = IntegrationConnection::query()
                ->where('provider', $form->key)
                ->when(! $isPerUser, fn (Builder $query): Builder => $query->whereNull('user_id'))
                ->where('status', '!=', ConnectionStatus::Disconnected)
                ->latest('id')
                ->first();

            if ($connection !== null) {
                $this->assertSameApp($form, $before, $settings);
            }

            if (! $settingsChanged && $changedSecrets === []) {
                return $app;
            }

            $app->fill(['settings' => $settings, 'updated_by' => $actor?->id]);

            if ($changedSecrets !== []) {
                $app->setCredentials($secrets);
            }

            $app->save();

            if ($settingsChanged) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'integrations.app.updated',
                    subject: $app,
                    subjectLabel: $form->label,
                    before: $before,
                    after: $settings,
                    actorId: $actor?->id,
                ));
            }

            if ($changedSecrets !== []) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'integrations.app.credentials_changed',
                    subject: $app,
                    subjectLabel: $form->label,
                    context: ['credential_fields_changed' => $changedSecrets],
                    actorId: $actor?->id,
                ));

                if ($connection !== null) {
                    CheckConnectionHealth::dispatch($connection->id);
                }
            }

            return $app;
        });
    }

    /**
     * @param  array<string, string>  $settings
     *
     * @throws ValidationException
     */
    private function assertComplete(ProviderDefinition $form, array $settings, #[SensitiveParameter] Credentials $secrets): void
    {
        $missing = [];

        foreach ($form->fields as $field) {
            if ($field->required && ! ($field->secret ? $secrets->has($field->key) : isset($settings[$field->key]))) {
                $missing[($field->secret ? 'credentials.' : 'settings.').$field->key] = __('The :field field is required.', ['field' => mb_strtolower($field->label)]);
            }
        }

        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }
    }

    /**
     * @param  array<string, string>  $before
     * @param  array<string, string>  $after
     *
     * @throws ValidationException
     */
    private function assertSameApp(ProviderDefinition $form, array $before, array $after): void
    {
        foreach ($form->settingFields() as $field) {
            if ($field->required && isset($before[$field->key]) && $before[$field->key] !== ($after[$field->key] ?? null)) {
                throw ValidationException::withMessages(["settings.{$field->key}" => __('Disconnect :provider first. The connection belongs to this app.', ['provider' => $form->label])]);
            }
        }
    }
}
