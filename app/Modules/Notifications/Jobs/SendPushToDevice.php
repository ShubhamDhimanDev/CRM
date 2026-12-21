<?php

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Platform\Enums\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use RuntimeException;

/**
 * Sends one message to one device through its browser's push service
 * (DES-0008 "Staff notifications").
 *
 * A device the push service no longer knows is deleted. Its errors name the
 * status only: the library's own texts hold the device's secret address.
 */
class SendPushToDevice implements ShouldQueue
{
    use Queueable;

    /**
     * Seconds the push service keeps the message for a device that is off.
     */
    private const int TIME_TO_LIVE = 86400;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 300];

    /**
     * @param  array{title: string, body: string, url: string|null, tag: string}  $message
     */
    public function __construct(
        public int $pushSubscriptionId,
        public array $message,
    ) {
        $this->onQueue(QueueName::Notifications->value);
    }

    public function handle(WebPush $webPush): void
    {
        $device = PushSubscription::query()->with('user')->find($this->pushSubscriptionId);

        if ($device === null || $device->user->deactivated_at !== null) {
            return;
        }

        $report = $webPush->sendOneNotification(
            new Subscription($device->endpoint, $device->public_key, $device->auth_token, $device->content_encoding),
            json_encode($this->message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            ['TTL' => self::TIME_TO_LIVE, 'urgency' => 'high'],
        );

        if ($report->isSuccess()) {
            $device->update(['last_used_at' => CarbonImmutable::now()]);

            return;
        }

        if ($report->isSubscriptionExpired()) {
            $device->delete();

            return;
        }

        $status = $report->getResponse()?->getStatusCode();

        if ($status === null) {
            throw new RuntimeException('The push service could not be reached.');
        }

        $failure = new RuntimeException("The push service refused a notification with status {$status}.");

        // Another try helps only when the service is busy or down.
        if ($status !== 429 && $status < 500) {
            $this->fail($failure);

            return;
        }

        throw $failure;
    }
}
