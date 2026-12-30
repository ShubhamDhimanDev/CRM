<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Models\Chat;

/**
 * The chats with a contact, for the panel on the contact's and the deal's
 * page (DES-0036). The caller checks that the user may view the contact and
 * use the chats.
 */
class ChatsOfContact
{
    public function __construct(private readonly ChatProviders $providers) {}

    /**
     * @return array{chats: list<array{id: int, app: string, unreadCount: int, isDone: bool, lastMessageAt: string}>}|null Null without any chat
     */
    public function panel(int $contactId): ?array
    {
        $chats = Chat::query()->where('contact_id', $contactId)->orderByDesc('last_message_at')->limit(10)->get();

        return $chats->isEmpty() ? null : ['chats' => array_values($chats->map(fn (Chat $chat): array => [
            'id' => $chat->id,
            'app' => $this->providers->label($chat->channel),
            'unreadCount' => $chat->unread_count,
            'isDone' => $chat->done_at !== null,
            'lastMessageAt' => $chat->last_message_at->toIso8601String(),
        ])->all())];
    }
}
