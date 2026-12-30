<?php

namespace App\Modules\Communications\Contracts;

use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Communications\Data\TextMessage;
use App\Modules\Communications\Enums\ChannelType;

/**
 * A provider that brings short texts to customers, such as an SMS service
 * (DES-0004 "Phase 1 contracts and adapters"). Integrations supplies the
 * adapters and tags them with this contract; `Queries\MessageChannels` finds
 * them.
 */
interface MessageChannel
{
    /**
     * The provider's key.
     */
    public function key(): string;

    public function channel(): ChannelType;

    /**
     * Whether it is connected and switched on.
     */
    public function isAvailable(): bool;

    /**
     * Whether customers can write back, for example STOP to opt out. A sender
     * that is a name instead of a number takes no replies.
     */
    public function acceptsReplies(): bool;

    /**
     * Hands the text to the provider. Called again with the same reference
     * when an earlier try failed or its outcome is unknown, so pass the
     * reference on where the provider can use it to refuse a second one.
     *
     * @return string|null The provider's id of the message
     *
     * @throws MessageNotDelivered with a reason staff may read; final when another try cannot help
     */
    public function send(TextMessage $message): ?string;
}
