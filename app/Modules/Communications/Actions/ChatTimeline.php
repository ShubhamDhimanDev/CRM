<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Communications\Enums\ChatDirection;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Communications\Queries\ChatProviders;

/**
 * What the timeline says about a chat (DES-0036): that somebody wrote, never
 * what. Several messages in a row are one entry, as people send one thought
 * in many of them.
 */
class ChatTimeline
{
    public const string RECEIVED = 'communications.chat_received';

    public const string SENT = 'communications.chat_sent';

    public const string NOT_SENT = 'communications.chat_not_sent';

    public function __construct(
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly ChatProviders $providers,
    ) {}

    public function received(ChatMessage $message, Chat $chat): void
    {
        if ($this->continues($message)) {
            return;
        }

        $this->record(self::RECEIVED, $message, $chat, __(':app message received', ['app' => $this->providers->label($chat->channel)]));
    }

    /**
     * Counts as contacting the customer.
     */
    public function sent(ChatMessage $message, Chat $chat, User $sender): void
    {
        if ($this->continues($message)) {
            return;
        }

        $this->record(self::SENT, $message, $chat, __(':app message sent', ['app' => $this->providers->label($chat->channel)]), $sender);
    }

    public function failed(ChatMessage $message, Chat $chat): void
    {
        $this->record(self::NOT_SENT, $message, $chat, __(':app message not delivered. :reason', [
            'app' => $this->providers->label($chat->channel),
            'reason' => (string) $message->error,
        ]), $message->sender);
    }

    /**
     * Whether the message before it, not long ago, went the same way.
     */
    private function continues(ChatMessage $message): bool
    {
        $before = ChatMessage::query()
            ->where('chat_id', $message->chat_id)
            ->where('id', '<', $message->id)
            ->orderByDesc('id')
            ->first(['id', 'direction', 'occurred_at']);

        return $before !== null
            && $before->direction === $message->direction
            && $before->occurred_at->diffInHours($message->occurred_at, absolute: true) < Chat::WINDOW_HOURS;
    }

    private function record(string $type, ChatMessage $message, Chat $chat, string $summary, ?User $actor = null): void
    {
        $this->recordTimelineEntry->handle(new TimelineEntry(
            type: $type,
            subject: $message,
            summary: $summary,
            context: $chat->context,
            contactId: $chat->contact_id,
            actor: $actor,
            properties: ['chat' => $chat->id],
            occurredAt: $type === self::NOT_SENT ? null : $message->occurred_at,
            countsAsContact: $type === self::SENT && $message->direction === ChatDirection::Outbound,
        ));
    }
}
