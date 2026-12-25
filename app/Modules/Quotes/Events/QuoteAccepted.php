<?php

namespace App\Modules\Quotes\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The customer accepted a quote online (DES-0009 "Events"), dispatched after
 * the transaction commits.
 */
final readonly class QuoteAccepted
{
    use Dispatchable;

    public function __construct(public int $quoteId) {}
}
