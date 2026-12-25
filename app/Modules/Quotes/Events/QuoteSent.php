<?php

namespace App\Modules\Quotes\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A draft became a sent quote (DES-0009 "Events"), dispatched after the
 * transaction commits; sending it again is no new event. The automation
 * trigger `quotes.quote_sent`.
 */
final readonly class QuoteSent
{
    use Dispatchable;

    public function __construct(
        public int $quoteId,
        public ?int $actorId,
    ) {}
}
