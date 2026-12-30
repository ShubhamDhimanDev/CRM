<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Activities\Actions\ChangeTimelineEntries;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Files a chat under a record, usually the deal it brought in (DES-0036).
 * What the timeline says about its messages from `$since` on moves along;
 * earlier ones stay with the deal they were about.
 */
class LinkChat
{
    public function __construct(private readonly ChangeTimelineEntries $changeTimelineEntries) {}

    /**
     * @param  bool  $isNewLead  Whether the record is a lead this chat brought in
     */
    public function handle(Chat $chat, Model $record, ChatMessage $since, bool $isNewLead = false): void
    {
        DB::transaction(function () use ($chat, $record, $since, $isNewLead): void {
            Chat::query()->whereKey($chat->id)->update([
                'context_type' => $record->getMorphClass(),
                'context_id' => $record->getKey(),
                ...($isNewLead ? ['lead_captured_at' => now()] : []),
            ]);
            $ids = ChatMessage::query()->where('chat_id', $chat->id)->where('id', '>=', $since->id)->get(['id'])->map(fn (ChatMessage $message): int => $message->id);
            $this->changeTimelineEntries->move(ChatMessage::ALIAS, array_values($ids->all()), $record);
        });
    }
}
