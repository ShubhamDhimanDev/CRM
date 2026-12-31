<?php

namespace App\Modules\Communications\Queries;

use App\Models\User;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Communications\Enums\ChatDirection;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;

/**
 * One chat with its last messages, oldest first (DES-0036). The caller checks
 * that the user may read it.
 */
class ChatDetail
{
    public const int PAGE = 50;

    private const int MAX = 1000;

    public function __construct(
        private readonly ChatProviders $providers,
        private readonly TimelineTargetRegistry $targets,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(User $user, Chat $chat, int $limit): array
    {
        $limit = max(self::PAGE, min($limit, self::MAX));
        $messages = $chat->messages()->with('sender:id,name')->orderByDesc('occurred_at')->orderByDesc('id')->limit($limit + 1)->get();

        $provider = $this->providers->working($chat);

        return [
            'id' => $chat->id,
            'app' => $this->providers->label($chat->channel),
            'contact' => [
                'name' => $chat->contact->display_name,
                'phone' => $chat->phone,
                'url' => route('contacts.show', $chat->contact, absolute: false),
            ],
            'profileName' => $chat->profile_name,
            'about' => $this->about($user, $chat),
            'isDone' => $chat->done_at !== null,
            'unreadCount' => $chat->unread_count,
            'isConnected' => $provider !== null,
            'textMax' => $provider?->textMax(),
            'hasTemplates' => $provider?->hasTemplates() === true,
            'windowEndsAt' => $chat->windowEndsAt()?->toIso8601String(),
            'messages' => array_values($messages->take($limit)->reverse()->map($this->message(...))->all()),
            'hasOlder' => $messages->count() > $limit,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function message(ChatMessage $message): array
    {
        $file = $message->file;

        return [
            'id' => $message->id,
            'isInbound' => $message->direction === ChatDirection::Inbound,
            'kind' => $message->kind->value,
            'kindLabel' => __($message->kind->label()),
            'text' => $message->text,
            'file' => $file === null ? null : [
                'name' => $file['name'] ?? null,
                'size' => $file['size'] ?? null,
                'isPicture' => isset(ChatMessage::PICTURES[$file['type']]),
                'isStored' => isset($file['path']),
                'problem' => $file['problem'] ?? null,
            ],
            'ad' => $message->ad === null ? null : ['headline' => $message->ad['headline'] ?? null],
            'status' => $message->status?->value,
            'error' => $message->error,
            'sender' => $message->sender?->name,
            'occurredAt' => $message->occurred_at->toIso8601String(),
        ];
    }

    /**
     * @return array{title: string, url: string|null}|null
     */
    private function about(User $user, Chat $chat): ?array
    {
        if ($chat->context === null || ! $user->can('view', $chat->context)) {
            return null;
        }

        $target = $this->targets->forRecord($chat->context);

        return ['title' => $target?->titleOf($chat->context) ?? '', 'url' => $target?->urlOf($chat->context)];
    }
}
