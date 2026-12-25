<?php

namespace App\Modules\Quotes\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Another quote of the deal took the place of a quote (DES-0009 "Events"),
 * dispatched after the transaction commits.
 */
final readonly class QuoteSuperseded
{
    use Dispatchable;

    /**
     * @param  int  $replacedById  The quote that took its place
     */
    public function __construct(
        public int $quoteId,
        public int $replacedById,
        public ?int $actorId,
    ) {}
}
