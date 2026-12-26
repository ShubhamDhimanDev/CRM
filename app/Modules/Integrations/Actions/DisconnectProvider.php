<?php

namespace App\Modules\Integrations\Actions;

use App\Models\User;
use App\Modules\Communications\Actions\DisconnectMailbox;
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
 * A provider that was connected by signing in is told first, best effort
 * (`ReleaseProviderAccount`); the audit entry says whether that worked. With
 * the connection of a user their mailbox is disconnected too. The caller
 * authorises `integrations.connection.manage`, or that it is the user's own.
 */
class DisconnectProvider
{
    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly RecordAudit $recordAudit,
        private readonly ReleaseProviderAccount $releaseProviderAccount,
        private readonly DisconnectMailbox $disconnectMailbox,
    ) {}

    /**
     * @param  User|null  $actor  The administrator; null for system work
     * @return bool Whether the connection was open (false: already disconnected, nothing written)
     */
    public function handle(?User $actor, IntegrationConnection $connection): bool
    {
        if (! $connection->status->isOpen()) {
            return false;
        }

        $released = $this->releaseProviderAccount->handle($connection);

        return DB::transaction(function () use ($actor, $connection, $released): bool {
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
                context: $released === null ? [] : ['released_at_provider' => $released],
                actorId: $actor?->id,
            ));

            if ($connection->user_id !== null) {
                $this->disconnectMailbox->ofUser($connection->user_id, $connection->provider, $actor);
            }

            return true;
        });
    }
}
