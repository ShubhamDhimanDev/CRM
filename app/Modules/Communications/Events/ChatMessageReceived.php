<?php

namespace App\Modules\Communications\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A customer wrote in a messaging app (DES-0036), something that may need an
 * answer. Dispatched after commit; carries ids only.
 *
 * `startsUnread` is true when everything before it had been read.
 */
final readonly class ChatMessageReceived
{
    use Dispatchable;

    public function __construct(
        public int $messageId,
        public int $chatId,
        public int $contactId,
        public bool $startsUnread,
    ) {}
}
