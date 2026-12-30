<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Communications\Contracts\ChatFailed;
use App\Modules\Communications\Data\ChatTemplate;
use App\Modules\Communications\Models\Chat;
use Illuminate\Support\Facades\Cache;

/**
 * The approved templates that can be sent in a chat. The provider is asked
 * again after a few minutes, so that a new template appears soon.
 */
class ChatTemplates
{
    private const int KEEP_SECONDS = 300;

    public function __construct(private readonly ChatProviders $providers) {}

    /**
     * @return list<ChatTemplate>
     *
     * @throws ChatFailed
     */
    public function for(Chat $chat): array
    {
        $provider = $this->providers->working($chat);

        if ($provider === null) {
            return [];
        }

        /** @var list<array{name: string, language: string, body: string, valueCount: int}> $templates */
        $templates = Cache::remember(
            "communications:chat-templates:{$chat->channel}:{$chat->account_id}",
            self::KEEP_SECONDS,
            fn (): array => array_map(fn (ChatTemplate $template): array => get_object_vars($template), $provider->templates()),
        );

        return array_map(fn (array $template): ChatTemplate => new ChatTemplate($template['name'], $template['language'], $template['body'], $template['valueCount']), $templates);
    }
}
