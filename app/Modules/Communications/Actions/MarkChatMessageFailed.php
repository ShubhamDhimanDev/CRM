<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Communications\Contracts\ChatFailed;
use App\Modules\Communications\Enums\ChatMessageStatus;
use App\Modules\Communications\Models\ChatMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Gives up on a message a user wrote in a chat: it is `failed`, and the
 * timeline says why. When it may have gone out all the same, it says so.
 */
class MarkChatMessageFailed
{
    public function __construct(private readonly ChatTimeline $timeline) {}

    public function handle(int $messageId, ?Throwable $exception): void
    {
        DB::transaction(function () use ($messageId, $exception): void {
            $message = ChatMessage::query()->lockForUpdate()->find($messageId);

            if ($message === null || $message->status !== ChatMessageStatus::Queued) {
                return;
            }

            $reason = match (true) {
                $message->attempted_at !== null => __('It is not known whether it was sent. Ask the customer before you send it again.'),
                $exception instanceof ChatFailed => $exception->getMessage(),
                default => __('The message could not be sent.'),
            };

            $message->update(['status' => ChatMessageStatus::Failed, 'error' => Str::limit($reason, ChatMessage::ERROR_MAX - 3)]);
            $this->timeline->failed($message, $message->chat);
        });
    }
}
