<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Communications\Contracts\ChatFailed;
use App\Modules\Communications\Data\ChatTemplate;
use App\Modules\Communications\Enums\ChatDirection;
use App\Modules\Communications\Enums\ChatMessageKind;
use App\Modules\Communications\Enums\ChatMessageStatus;
use App\Modules\Communications\Jobs\SendChatMessage;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Communications\Queries\ChatProviders;
use App\Modules\Communications\Queries\ChatTemplates;
use App\Modules\Contacts\Actions\EnsureContactNotErased;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Answers a customer in a chat (DES-0036 "Answering"). The message is stored
 * and on the timeline at once and sent in the background; the same key is
 * sent once.
 *
 * Any text may be sent until 24 hours after the customer's last message, a
 * rule of Meta; after that only a template Meta approved, where the app has
 * them. The caller checks that the user may answer in the chat.
 */
class SendChatReply
{
    public function __construct(
        private readonly ChatProviders $providers,
        private readonly ChatTemplates $templates,
        private readonly ChatTimeline $timeline,
        private readonly EnsureContactNotErased $ensureNotErased,
    ) {}

    /**
     * @throws ValidationException keyed `chat` or `text`
     */
    public function text(User $actor, Chat $chat, string $text, string $key): ChatMessage
    {
        return $this->send($actor, $chat, $key, ['kind' => ChatMessageKind::Text, 'text' => $text]);
    }

    /**
     * @param  list<string>  $values  What goes in the places of the template
     *
     * @throws ValidationException keyed `chat`, `template` or `values`
     */
    public function template(User $actor, Chat $chat, string $name, string $language, array $values, string $key): ChatMessage
    {
        try {
            $template = array_find(
                $this->templates->for($chat),
                fn (ChatTemplate $template): bool => $template->name === $name && $template->language === $language,
            );
        } catch (ChatFailed $exception) {
            throw ValidationException::withMessages(['template' => $exception->getMessage()]);
        }

        if ($template === null) {
            throw ValidationException::withMessages(['template' => __('Choose a template from the list.')]);
        }

        if (count($values) !== $template->valueCount) {
            throw ValidationException::withMessages(['values' => __('Fill in every place of the template.')]);
        }

        return $this->send($actor, $chat, $key, [
            'kind' => ChatMessageKind::Template,
            'text' => $template->textWith($values),
            'template' => ['name' => $name, 'language' => $language, 'values' => $values],
        ]);
    }

    /**
     * @param  array<string, mixed>  $content
     *
     * @throws ValidationException
     */
    private function send(User $actor, Chat $chat, string $key, array $content): ChatMessage
    {
        $provider = $this->providers->working($chat);

        if ($provider === null) {
            throw ValidationException::withMessages(['chat' => __('The account this chat was written to is not connected any more.')]);
        }

        if ($content['kind'] === ChatMessageKind::Text && mb_strlen((string) $content['text']) > $provider->textMax()) {
            throw ValidationException::withMessages(['text' => __(':app takes no more than :max characters.', ['app' => $provider->label(), 'max' => $provider->textMax()])]);
        }

        try {
            return DB::transaction(function () use ($actor, $chat, $key, $content, $provider): ChatMessage {
                $sent = $this->sentBefore($chat, $key);

                if ($sent !== null) {
                    return $sent;
                }

                $this->ensureNotErased->handle($chat->contact_id, 'chat');
                $chat = Chat::query()->lockForUpdate()->findOrFail($chat->id);

                if ($content['kind'] === ChatMessageKind::Text && $chat->windowEndsAt() === null) {
                    throw ValidationException::withMessages(['text' => $provider->hasTemplates()
                        ? __('The customer last wrote more than 24 hours ago. Send a template instead.')
                        : __('The customer last wrote more than 24 hours ago. :app takes no answer until they write again.', ['app' => $provider->label()])]);
                }

                $now = CarbonImmutable::now()->startOfSecond();
                $message = ChatMessage::query()->create([
                    ...$content,
                    'chat_id' => $chat->id,
                    'direction' => ChatDirection::Outbound,
                    'status' => ChatMessageStatus::Queued,
                    'idempotency_key' => $key,
                    'sent_by' => $actor->id,
                    'occurred_at' => $now,
                ]);
                $chat->update(['last_message_at' => $now, 'unread_count' => 0]);
                $this->timeline->sent($message, $chat, $actor);
                SendChatMessage::dispatch($message->id)->afterCommit();

                return $message;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // A double click: the other one came first.
            return $this->sentBefore($chat, $key) ?? throw $exception;
        }
    }

    /**
     * @throws ValidationException when the key was used in another chat
     */
    private function sentBefore(Chat $chat, string $key): ?ChatMessage
    {
        $message = ChatMessage::query()->where('idempotency_key', $key)->first();

        if ($message !== null && $message->chat_id !== $chat->id) {
            throw ValidationException::withMessages(['chat' => __('This message cannot be sent. Write it again.')]);
        }

        return $message;
    }
}
