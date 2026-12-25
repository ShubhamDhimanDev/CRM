<?php

namespace App\Modules\Quotes\Data;

use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Quotes\Models\Quote;

/**
 * A sent quote and what became of its email.
 */
final readonly class SentQuote
{
    /**
     * @param  CustomerMessage|null  $message  Waiting to be sent, or `skipped` with the reason; null when the email could not be made
     */
    public function __construct(
        public Quote $quote,
        public ?CustomerMessage $message,
    ) {}
}
