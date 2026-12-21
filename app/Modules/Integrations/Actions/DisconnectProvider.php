<?php

namespace App\Modules\Integrations\Actions;

use App\Models\User;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;

/**
 * Disconnects a provider (DES-0004 "OAuth flow", step 4): deletes the
 * stored secrets, sets `disconnected` and audits
 * `integrations.connection.disconnected`. The row stays for the history and
 * for webhook calls that point at it.
 *
 * Revoking the grant at the provider (best effort, before the secrets are
 * deleted) comes with the OAuth adapters; API-key providers have nothing to
 * revoke. The caller authorises `integrations.connection.manage`.
 */
class DisconnectProvider
{
    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  User|null  $actor  The administrator; null for system work
     * @return bool Whether the connection was open (false: already disconnected, nothing written)
     */
    public function handle(?User $actor, IntegrationConnection $connection): bool
    {
        return DB::transaction(function () use ($actor, $connection): bool {
            $connection = IntegrationConnection::query()->lockForUpdate()->findOrFail($connection->id);

            if ($connection->status === ConnectionStatus::Disconnected) {
                return false;
            }

            $before = $connection->status;

            $connection->forceFill([
                'credentials' => null,
                'status' => ConnectionStatus::Disconnected,
                'token_expires_at' => null,
            ])->save();

            $providerLabel = $this->providers->get($connection->provider)->label ?? $connection->provider;

            $this->recordAudit->handle(new AuditEntry(
                event: 'integrations.connection.disconnected',
                subject: $connection,
                subjectLabel: "{$providerLabel}: {$connection->label}",
                before: ['status' => $before],
                after: ['status' => ConnectionStatus::Disconnected],
                actorId: $actor?->id,
            ));

            return true;
        });
    }
}
