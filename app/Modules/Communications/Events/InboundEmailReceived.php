<?php

namespace App\Modules\Communications\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A contact wrote to a connected mailbox (DES-0001 "Events"). Dispatched
 * after commit; carries ids only.
 */
final readonly class InboundEmailReceived
{
    use Dispatchable;

    public function __construct(
        public int $emailId,
        public int $threadId,
        public int $contactId,
        public ?string $contextType,
        public ?int $contextId,
        public bool $isAutomatic,
    ) {}
}
