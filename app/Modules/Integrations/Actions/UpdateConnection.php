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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Changes a connection's label, settings or secrets (DES-0004 "Secrets
 * handling"). A secret left out keeps its stored value, so the edit form
 * never needs the old values.
 *
 * Audited as `integrations.connection.updated` (label, settings and status,
 * before and after) and, when a secret changed,
 * `integrations.connection.credentials_changed` naming the changed fields
 * only. When the provider has a health checker, a change of secrets or
 * settings sets the connection `pending`, clears its old error and queues a
 * check after commit; so does entering a secret of a `revoked` connection
 * again, even the same one. A save that changes nothing records nothing.
 *
 * Stored secrets that can no longer be read count as missing: the required
 * ones must be entered again, and the save replaces them all. Disconnected connections cannot be changed: connect the
 * provider again. OAuth and per-user connections hold tokens from their own
 * sign-in flow, not from the form, so they are refused too. The caller
 * authorises `integrations.connection.manage`.
 */
class UpdateConnection
{
    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  User|null  $actor  The administrator; null for system work
     * @param  array<string, mixed>  $settings  Non-secret field values; every setting field is replaced
     * @param  Credentials  $changes  New secret values; fields left out keep their value
     *
     * @throws ValidationException when the connection is disconnected, belongs to a sign-in flow, misses a secret that must be entered again, or its provider is no longer installed
     */
    public function handle(?User $actor, IntegrationConnection $connection, string $label, array $settings, #[SensitiveParameter] Credentials $changes): IntegrationConnection
    {
        $definition = $this->providers->get($connection->provider);

        if ($definition === null) {
            throw ValidationException::withMessages(['connection' => __('The ":provider" integration is no longer installed.', ['provider' => $connection->provider])]);
        }

        if ($connection->user_id !== null || ! $definition->connectsWithForm()) {
            throw ValidationException::withMessages(['connection' => __(':provider is connected through its own sign-in flow.', ['provider' => $definition->label])]);
        }

        $needsCheck = false;

        $connection = DB::transaction(function () use ($actor, $connection, $definition, $label, $settings, $changes, &$needsCheck): IntegrationConnection {
            $connection = IntegrationConnection::query()->lockForUpdate()->findOrFail($connection->id);

            if ($connection->status === ConnectionStatus::Disconnected) {
                throw ValidationException::withMessages(['connection' => __('This connection is disconnected. Connect :provider again instead.', ['provider' => $definition->label])]);
            }

            $current = $connection->secrets();
            $changes = $changes->only($definition->secretKeys());
            $merged = $current->merge($changes);
            $changedSecrets = $current->changedKeys($merged);
            $credentialsChanged = $changedSecrets !== [];

            if ($connection->hasUnreadableCredentials()) {
                $this->assertRequiredSecrets($definition, $merged);
                $credentialsChanged = true;
            }

            $settings = $definition->settingValues($settings);
            $settingsChanged = ! $connection->hasSettings($settings);
            $connection->label = $label;

            if ($settingsChanged) {
                $connection->settings = $settings;
            }

            if ($credentialsChanged) {
                $connection->setCredentials($merged);
            }

            $enteredAgain = $connection->status === ConnectionStatus::Revoked && ! $changes->isEmpty();
            $needsCheck = $definition->checker !== null && ($credentialsChanged || $settingsChanged || $enteredAgain);

            if ($needsCheck) {
                $connection->fill(['status' => ConnectionStatus::Pending, 'last_error' => null]);
            }

            $changed = array_values(array_intersect(['label', 'settings', 'status'], array_keys($connection->getDirty())));

            if ($changed === [] && ! $credentialsChanged) {
                return $connection;
            }

            $before = [];
            $after = [];

            foreach ($changed as $key) {
                $before[$key] = $connection->getOriginal($key);
                $after[$key] = $connection->getAttributeValue($key);
            }

            $connection->save();
            $subjectLabel = "{$definition->label}: {$connection->label}";

            if ($changed !== []) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'integrations.connection.updated',
                    subject: $connection,
                    subjectLabel: $subjectLabel,
                    before: $before,
                    after: $after,
                    actorId: $actor?->id,
                ));
            }

            if ($credentialsChanged) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'integrations.connection.credentials_changed',
                    subject: $connection,
                    subjectLabel: $subjectLabel,
                    context: ['credential_fields_changed' => $changedSecrets],
                    actorId: $actor?->id,
                ));
            }

            return $connection;
        });

        if ($needsCheck) {
            CheckConnectionHealth::dispatch($connection->id);
        }

        return $connection;
    }

    /**
     * @throws ValidationException when a required secret was not entered
     */
    private function assertRequiredSecrets(ProviderDefinition $definition, #[SensitiveParameter] Credentials $credentials): void
    {
        $missing = [];

        foreach ($definition->secretFields() as $field) {
            if ($field->required && ! $credentials->has($field->key)) {
                $missing["credentials.{$field->key}"] = __('The stored keys can no longer be read. Enter the :field again.', ['field' => mb_strtolower($field->label)]);
            }
        }

        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }
    }
}
