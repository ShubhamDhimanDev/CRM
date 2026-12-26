<?php

namespace App\Modules\Integrations\Listeners;

use App\Modules\Communications\Actions\DisconnectMailbox;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Events\ConnectionStatusChanged;
use App\Modules\Integrations\Models\IntegrationConnection;

/**
 * A mailbox whose sign-in the provider refuses for good is disconnected
 * (DES-0012 "Disconnecting"), which tells its owner.
 */
class DisconnectRevokedMailbox
{
    public function __construct(private readonly DisconnectMailbox $disconnectMailbox) {}

    public function handle(ConnectionStatusChanged $event): void
    {
        if ($event->to !== ConnectionStatus::Revoked) {
            return;
        }

        $connection = IntegrationConnection::query()->find($event->connectionId);

        if ($connection?->user_id !== null && $connection->status === ConnectionStatus::Revoked) {
            $this->disconnectMailbox->ofUser($connection->user_id, $connection->provider, null);
        }
    }
}
