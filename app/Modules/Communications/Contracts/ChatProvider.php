<?php

namespace App\Modules\Communications\Contracts;

use App\Modules\Communications\Data\ChatFile;
use App\Modules\Communications\Data\ChatTemplate;
use App\Modules\Communications\Data\OutgoingChatMessage;

/**
 * A messaging app customers write to the business with, such as WhatsApp
 * or Messenger (DES-0036, #11). Integrations has the adapters; what comes in is handed to
 * `Actions\ReceiveChatMessage` and `Actions\RecordChatMessageStatus`.
 */
interface ChatProvider
{
    /**
     * The `channel` of its chats.
     */
    public function key(): string;

    public function label(): string;

    /**
     * Whether an account is connected and works.
     */
    public function isAvailable(): bool;

    /**
     * The business's own number or page that is connected now; null without one.
     */
    public function accountId(): ?string;

    /**
     * The longest text it takes.
     */
    public function textMax(): int;

    /**
     * Whether it has approved texts, which may be sent when no free text may.
     */
    public function hasTemplates(): bool;

    /**
     * Hands over one message.
     *
     * @return string The provider's id of it
     *
     * @throws ChatFailed
     */
    public function send(OutgoingChatMessage $message): string;

    /**
     * The texts the provider approved, which may be sent at any time. Somebody
     * is waiting for them.
     *
     * @return list<ChatTemplate>
     *
     * @throws ChatFailed
     */
    public function templates(): array;

    /**
     * A file a customer sent, by the provider's id of it.
     *
     * @throws ChatFailed also when it is larger
     */
    public function file(string $fileId, int $maxBytes): ChatFile;
}
