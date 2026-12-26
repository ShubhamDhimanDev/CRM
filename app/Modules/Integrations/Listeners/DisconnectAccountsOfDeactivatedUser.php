<?php

namespace App\Modules\Integrations\Listeners;

use App\Models\User;
use App\Modules\Integrations\Actions\DisconnectProvider;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Events\UserDeactivated;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Forgets the sign-ins of a user who left (DES-0012 E8), such as that of
 * their mailbox. Also while Integrations is switched off.
 */
class DisconnectAccountsOfDeactivatedUser implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 5;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(private readonly DisconnectProvider $disconnectProvider) {}

    public function viaQueue(): string
    {
        return QueueName::Integrations->value;
    }

    public function handle(UserDeactivated $event): void
    {
        if (User::query()->whereKey($event->userId)->whereNotNull('deactivated_at')->doesntExist()) {
            return;
        }

        $connections = IntegrationConnection::query()
            ->where('user_id', $event->userId)
            ->where('status', '!=', ConnectionStatus::Disconnected)
            ->get();

        foreach ($connections as $connection) {
            $this->disconnectProvider->handle(null, $connection);
        }
    }
}
