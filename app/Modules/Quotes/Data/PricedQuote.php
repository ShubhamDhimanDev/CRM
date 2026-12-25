<?php

namespace App\Modules\Quotes\Data;

use App\Modules\Catalogue\Data\DocumentTotals;
use App\Modules\Platform\Data\Currency;

/**
 * Checked quote lines with their totals, ready to store or to show.
 */
final readonly class PricedQuote
{
    /**
     * @param  list<array{id: int|null, columns: array<string, mixed>}>  $lines  The id of the line to change, null for a new one
     * @param  QuoteMargin  $margin  Only for users who may see cost prices
     */
    public function __construct(
        public array $lines,
        public DocumentTotals $totals,
        public QuoteMargin $margin,
        public Currency $currency,
    ) {}
}
