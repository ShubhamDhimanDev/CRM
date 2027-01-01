<?php

namespace App\Modules\Communications\Jobs;

use App\Modules\Communications\Actions\MarkChatMessageFailed;
use App\Modules\Communications\Actions\RecordChatMessageStatus;
use App\Modules\Communications\Contracts\ChatFailed;
use App\Modules\Communications\Data\OutgoingChatMessage;
use App\Modules\Communications\Enums\ChatMessageStatus;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Communications\Queries\ChatProviders;
use App\Modules\Platform\Enums\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Hands one message a user wrote to the messaging app (DES-0036 "Answering").
 *
 * A message never goes out twice. `attempted_at` is written before the
 * provider is asked; when no clear answer comes, or the worker stops, it is
 * given up and says so. A report of the provider puts that right when the
 * message went out after all (`RecordChatMessageStatus`).
 */
class SendChatMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    private const int RETRY_SECONDS = 30;

    public function __construct(public int $messageId)
    {
        $this->onQueue(QueueName::Integrations->value);
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("chat-message:{$this->messageId}"))->releaseAfter(self::RETRY_SECONDS)->expireAfter(120)];
    }

    public function handle(ChatProviders $providers): void
    {
        $message = ChatMessage::query()->with('chat')->find($this->messageId);

        if ($message === null || $message->status !== ChatMessageStatus::Queued) {
            return;
        }

        $provider = $providers->working($message->chat);

        if ($provider === null) {
            $this->fail(new ChatFailed(__('The account this chat was written to is not connected any more.')));

            return;
        }

        if ($message->attempted_at !== null) {
            $this->fail(new ChatFailed(__('The message could not be sent.'), isOutcomeUnknown: true));

            return;
        }

        $message->update(['attempted_at' => CarbonImmutable::now()]);

        try {
            $providerId = $provider->send(new OutgoingChatMessage(
                reference: RecordChatMessageStatus::referenceOf($message),
                phone: $message->chat->phone,
                customerId: $message->chat->customer_id,
                text: $message->template === null ? $message->text : null,
                template: $message->template,
            ));
        } catch (ChatFailed $exception) {
            if (! $exception->isOutcomeUnknown) {
                $message->update(['attempted_at' => null]);
            }

            if ($exception->canRetry && $this->attempts() < $this->tries) {
                $this->release(max($exception->retryAfter ?? 0, self::RETRY_SECONDS * $this->attempts()));
            } else {
                $this->fail($exception);
            }

            return;
        }

        // A report may have come in between, which says more than "sent".
        ChatMessage::query()->whereKey($message->id)->where('status', ChatMessageStatus::Queued)->update([
            'status' => ChatMessageStatus::Sent,
            'provider_message_id' => $providerId,
            'attempted_at' => null,
        ]);
    }

    /**
     * After the last try, or at once when another try cannot help.
     */
    public function failed(?Throwable $exception): void
    {
        app(MarkChatMessageFailed::class)->handle($this->messageId, $exception);
    }
}
