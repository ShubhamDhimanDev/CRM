<?php

namespace App\Modules\Integrations\Listeners;

use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Events\ConnectionStatusChanged;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Queries\PermissionHolders;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Alerts the people who can fix it when a connection stops working (DES-0004
 * "Health"): notification type `integrations.connection_failed`.
 *
 * Recipients are the active holders of `integrations.connection.manage`
 * (Owners included) and, for a mailbox, its owner, unless it is revoked: then
 * Communications tells them that it was disconnected. At most one alert per
 * connection and UTC clock hour. The text leaves the error out; it is on the
 * connections page. Nothing is sent when the connection works again by the
 * time the alert goes out.
 */
class NotifyConnectionProblem implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    /**
     * The notification type Integrations registers.
     */
    public const string TYPE = 'integrations.connection_failed';

    public const string PERMISSION = 'integrations.connection.manage';

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly PermissionHolders $permissionHolders,
        private readonly ProviderRegistry $providers,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Integrations->value;
    }

    public function shouldQueue(ConnectionStatusChanged $event): bool
    {
        return self::isProblem($event->to);
    }

    public function handle(ConnectionStatusChanged $event): void
    {
        $connection = IntegrationConnection::query()->with('user')->find($event->connectionId);

        if ($connection === null || ! self::isProblem($connection->status)) {
            return;
        }

        $recipients = $this->permissionHolders->activeUsersWith(self::PERMISSION);

        if ($connection->user !== null && $connection->status !== ConnectionStatus::Revoked) {
            $recipients->push($connection->user);
        }

        $provider = $this->providers->get($connection->provider)->label ?? $connection->provider;

        $this->notifyUsers->handle(
            self::TYPE,
            $recipients,
            new NotificationData(
                title: __('Connection problem: :label', ['label' => $connection->label]),
                body: $connection->status === ConnectionStatus::Revoked
                    ? __(':provider no longer accepts the stored keys. Connect it again.', ['provider' => $provider])
                    : __('The last call to :provider failed. The connections page has the details.', ['provider' => $provider]),
                url: route('integrations.connections.index', absolute: false),
            ),
            "connection:{$connection->id}:".CarbonImmutable::now('UTC')->format('YmdH'),
        );
    }

    private static function isProblem(ConnectionStatus $status): bool
    {
        return $status === ConnectionStatus::Error || $status === ConnectionStatus::Revoked;
    }
}
