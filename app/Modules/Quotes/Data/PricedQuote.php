<?php

namespace App\Modules\Quotes\Data;

use App\Modules\Catalogue\Data\DocumentDiscount;
use App\Modules\Catalogue\Data\DocumentTotals;
use App\Modules\Catalogue\Models\Promotion;
use App\Modules\Platform\Data\Currency;

/**
 * Checked quote lines with their totals, ready to store or to show.
 */
final readonly class PricedQuote
{
    /**
     * @param  list<array{id: int|null, columns: array<string, mixed>}>  $lines  The id of the line to change, null for a new one
     * @param  DocumentDiscount|null  $discount  On the whole quote, entered by hand or from the promotion
     * @param  Promotion|null  $promotion  The first-order promotion behind that discount
     * @param  QuoteMargin  $margin  Only for users who may see cost prices
     */
    public function __construct(
        public array $lines,
        public DocumentTotals $totals,
        public QuoteMargin $margin,
        public Currency $currency,
        public ?DocumentDiscount $discount = null,
        public ?Promotion $promotion = null,
    ) {}
}
