<?php

namespace App\Modules\Communications\Queries;

use App\Models\User;
use App\Modules\Communications\Access\ChatAccess;
use App\Modules\Communications\Enums\ChatDirection;
use App\Modules\Communications\Enums\ChatFilter;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Queries\ContactSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The chats a user can see, the last one first (DES-0036). A search looks for
 * the customer, not in what was written, which is encrypted.
 */
class ChatList
{
    public const int PAGE = 30;

    private const int MAX = 300;

    private const int EXCERPT = 90;

    public function __construct(
        private readonly ChatAccess $access,
        private readonly ContactSearch $contactSearch,
        private readonly ChatProviders $providers,
    ) {}

    /**
     * @return array{chats: list<array<string, mixed>>, hasMore: bool, unreadCount: int}
     */
    public function handle(User $user, ChatFilter $filter, string $search, int $limit): array
    {
        $limit = max(self::PAGE, min($limit, self::MAX));

        $chats = $this->access->visibleTo($user)
            ->with(['contact:id,display_name,deleted_at', 'latestMessage'])
            ->when($filter === ChatFilter::Open, fn (Builder $query): Builder => $query->whereNull('done_at'))
            ->when($filter === ChatFilter::Unread, fn (Builder $query): Builder => $query->where('unread_count', '>', 0))
            ->when($filter === ChatFilter::Done, fn (Builder $query): Builder => $query->whereNotNull('done_at'))
            ->when(trim($search) !== '', function (Builder $query) use ($search): void {
                $contacts = Contact::query()->select('contacts.id');
                $this->contactSearch->constrain($contacts, $search);
                $query->whereIn('contact_id', $contacts);
            })
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get();

        return [
            'chats' => array_values($chats->take($limit)->map(fn (Chat $chat): array => [
                'id' => $chat->id,
                'app' => $this->providers->label($chat->channel),
                'contact' => $chat->contact->display_name,
                'excerpt' => $this->excerpt($chat->latestMessage),
                'isAnswered' => $chat->latestMessage?->direction === ChatDirection::Outbound,
                'unreadCount' => $chat->unread_count,
                'isDone' => $chat->done_at !== null,
                'lastMessageAt' => $chat->last_message_at->toIso8601String(),
            ])->all()),
            'hasMore' => $chats->count() > $limit,
            'unreadCount' => $this->access->visibleTo($user)->where('unread_count', '>', 0)->count(),
        ];
    }

    private function excerpt(?ChatMessage $message): string
    {
        return match (true) {
            $message === null => '',
            $message->text === null || $message->text === '' => __($message->kind->label()),
            default => Str::limit(Str::squish($message->text), self::EXCERPT),
        };
    }
}
