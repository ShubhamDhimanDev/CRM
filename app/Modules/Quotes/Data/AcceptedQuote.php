<?php

namespace App\Modules\Quotes\Data;

use App\Modules\Catalogue\Data\DocumentDiscount;
use App\Modules\Catalogue\Data\DocumentTotals;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Enums\TaxRounding;

/**
 * The quote a customer accepted, for the invoice (DES-0009 "What TASK-0009
 * consumes"): its lines, its own tax setup and its totals. Calculating the
 * lines again with these settings gives the same totals.
 */
final readonly class AcceptedQuote
{
    /**
     * @param  list<AcceptedQuoteLine>  $lines  In the order of the quote
     * @param  Money  $dealValue  What the deal is worth by this quote, with or without tax as the prices are
     */
    public function __construct(
        public int $id,
        public string $number,
        public ?string $title,
        public Currency $currency,
        public bool $pricesIncludeTax,
        public TaxRounding $taxRounding,
        public ?DocumentDiscount $discount,
        public array $lines,
        public DocumentTotals $totals,
        public Money $dealValue,
    ) {}
}
