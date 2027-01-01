<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Communications\Enums\ChatDirection;
use App\Modules\Communications\Enums\ChatMessageStatus;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use Carbon\CarbonImmutable;

/**
 * What a messaging app reports about a whole chat, not about one message
 * (DES-0045): everything sent up to a moment was delivered or read. A message
 * that failed or waits is left alone, and a status never goes backwards.
 */
class RecordChatProgress
{
    public function handle(string $channel, string $accountId, string $customerId, ChatMessageStatus $status, CarbonImmutable $until): void
    {
        $earlier = array_values(array_filter(
            [ChatMessageStatus::Sent, ChatMessageStatus::Delivered],
            fn (ChatMessageStatus $current): bool => $current->canBecome($status),
        ));

        ChatMessage::query()
            ->where('direction', ChatDirection::Outbound)
            ->whereIn('status', $earlier)
            ->where('occurred_at', '<=', $until)
            ->whereIn('chat_id', Chat::query()->select('id')
                ->where('channel', $channel)
                ->where('account_id', $accountId)
                ->where('customer_id', $customerId))
            ->update(['status' => $status]);
    }
}
