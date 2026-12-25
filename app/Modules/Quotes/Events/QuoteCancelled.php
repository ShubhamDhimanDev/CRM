<?php

namespace App\Modules\Quotes\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A draft or sent quote was cancelled (DES-0009 "Events"), dispatched after
 * the transaction commits. Without an actor when its deal was deleted.
 */
final readonly class QuoteCancelled
{
    use Dispatchable;

    public function __construct(
        public int $quoteId,
        public ?int $actorId,
    ) {}
}
