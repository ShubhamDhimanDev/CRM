<?php

namespace App\Modules\Integrations\Listeners;

use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Events\WebhookCallFailed;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Queries\PermissionHolders;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Alerts the connection managers when an inbound webhook could not be handled
 * (DES-0004 "Inbound webhook pipeline", step 10): notification type
 * `integrations.webhook_failed`, at most one per provider and UTC clock hour.
 */
class NotifyWebhookFailed implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    /**
     * The notification type Integrations registers.
     */
    public const string TYPE = 'integrations.webhook_failed';

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly PermissionHolders $permissionHolders,
        private readonly ProviderRegistry $providers,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Integrations->value;
    }

    public function handle(WebhookCallFailed $event): void
    {
        $provider = $this->providers->get($event->provider)->label ?? $event->provider;

        $this->notifyUsers->handle(
            self::TYPE,
            $this->permissionHolders->activeUsersWith(NotifyConnectionProblem::PERMISSION),
            new NotificationData(
                title: __('Data from :provider was not processed', ['provider' => $provider]),
                body: __('A message from :provider arrived but could not be processed after several tries. It is kept for :days days and can be processed again.', [
                    'provider' => $provider,
                    'days' => '90',
                ]),
                url: route('integrations.connections.index', absolute: false),
            ),
            "webhook:{$event->provider}:".CarbonImmutable::now('UTC')->format('YmdH'),
        );
    }
}
