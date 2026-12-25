<?php

namespace App\Modules\Catalogue\Data;

use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Enums\TaxRounding;

/**
 * What `CalculateTotals` works out: the lines of a quote or invoice with the
 * document's own tax settings, not today's (DES-0009 T2).
 */
final readonly class DocumentInput
{
    /**
     * @param  list<DocumentLineInput>  $lines
     */
    public function __construct(
        public array $lines,
        public bool $pricesIncludeTax,
        public TaxRounding $rounding,
        public Currency $currency,
        public ?DocumentDiscount $discount = null,
    ) {}
}
