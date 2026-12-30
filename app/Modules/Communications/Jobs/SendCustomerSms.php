<?php

namespace App\Modules\Communications\Jobs;

use App\Modules\Communications\Actions\MarkMessageFailed;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Communications\Data\TextMessage;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Communications\Queries\MessageChannels;
use App\Modules\Platform\Enums\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Hands one stored SMS to the connected provider (DES-0008 "Sending"). After
 * the last try the message is `failed`, and the timeline says so.
 *
 * It runs at least once: a worker that stops right after the provider
 * accepted the SMS sends it again, with the same reference.
 */
class SendCustomerSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 300];

    public function __construct(public int $messageId)
    {
        $this->onQueue(QueueName::Integrations->value);
    }

    public function handle(MessageChannels $channels, MarketingConsent $consent): void
    {
        $message = CustomerMessage::query()->find($this->messageId);

        if ($message === null || $message->status !== MessageStatus::Queued) {
            return;
        }

        // Opted out while the SMS waited.
        if ($message->is_marketing && ! $consent->allowsAddress($message->contact_id, $message->to_address)) {
            $message->update(['status' => MessageStatus::Skipped, 'error' => SendCustomerMessage::unsubscribedReason()]);

            return;
        }

        $channel = $channels->find(ChannelType::Sms);

        if ($channel === null) {
            $this->fail(new MessageNotDelivered(__('No SMS service is connected any more.')));

            return;
        }

        try {
            $providerId = $channel->send(new TextMessage((string) $message->to_address, $message->body, "message-{$message->id}", tracksDelivery: true));
        } catch (MessageNotDelivered $exception) {
            if ($exception->isFinal) {
                $this->fail($exception);

                return;
            }

            throw $exception;
        }

        $message->update([
            'status' => MessageStatus::Sent,
            'sent_at' => CarbonImmutable::now(),
            'provider_message_id' => Str::limit((string) $providerId, 191, '') ?: null,
        ]);
    }

    /**
     * After the last try, or at once when another try cannot help.
     */
    public function failed(?Throwable $exception): void
    {
        app(MarkMessageFailed::class)->handle($this->messageId, $exception);
    }
}
