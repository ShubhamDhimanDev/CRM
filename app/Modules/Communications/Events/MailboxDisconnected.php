<?php

namespace App\Modules\Communications\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A mailbox is no longer read or written from (DES-0012 "Disconnecting").
 * Dispatched after commit; carries ids only.
 */
final readonly class MailboxDisconnected
{
    use Dispatchable;

    /**
     * @param  int|null  $actorId  Who disconnected it; null when the provider refused the sign-in or the system did it
     */
    public function __construct(
        public int $mailboxId,
        public int $userId,
        public ?int $actorId,
    ) {}
}
