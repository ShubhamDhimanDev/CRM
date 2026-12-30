<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Communications\Enums\ChatDirection;
use App\Modules\Communications\Enums\ChatMessageStatus;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What the provider reports about a message the CRM sent: delivered, read or
 * not delivered (DES-0036). It is found by the CRM's own reference, as a
 * report can come before the answer to the sending did, else by the
 * provider's id.
 */
class RecordChatMessageStatus
{
    private const string REFERENCE = 'chat-message-';

    public function __construct(private readonly ChatTimeline $timeline) {}

    public static function referenceOf(ChatMessage $message): string
    {
        return self::REFERENCE.$message->id;
    }

    /**
     * @return bool Whether the CRM sent the message
     */
    public function handle(string $channel, string $accountId, string $providerMessageId, ?string $reference, ChatMessageStatus $status, ?string $error = null): bool
    {
        return DB::transaction(function () use ($channel, $accountId, $providerMessageId, $reference, $status, $error): bool {
            $id = $reference !== null && preg_match('/^'.self::REFERENCE.'(\d{1,18})$/D', $reference, $found) === 1 ? (int) $found[1] : null;

            $message = ChatMessage::query()
                ->where('direction', ChatDirection::Outbound)
                ->where(fn (Builder $query): Builder => $query
                    ->where('provider_message_id', $providerMessageId)
                    ->when($id !== null, fn (Builder $query): Builder => $query->orWhere(fn (Builder $own): Builder => $own->whereKey($id)->whereNull('provider_message_id'))))
                ->whereIn('chat_id', Chat::query()->select('id')->where('channel', $channel)->where('account_id', $accountId))
                ->lockForUpdate()
                ->first();

            if ($message === null) {
                return false;
            }

            if (! $message->status?->canBecome($status)) {
                return true;
            }

            $hasFailed = $status === ChatMessageStatus::Failed;
            $message->update([
                'provider_message_id' => $providerMessageId,
                'status' => $status,
                'attempted_at' => null,
                'error' => $hasFailed ? Str::limit($error ?? __('The message could not be delivered.'), ChatMessage::ERROR_MAX - 3) : null,
            ]);

            if ($hasFailed) {
                $this->timeline->failed($message, $message->chat);
            }

            return true;
        });
    }
}
