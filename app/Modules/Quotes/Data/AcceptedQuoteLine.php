<?php

namespace App\Modules\Quotes\Data;

use App\Modules\Catalogue\Data\DocumentDiscount;
use App\Modules\Catalogue\Data\DocumentLineTotals;
use App\Modules\Catalogue\Data\DocumentTaxRate;
use App\Modules\Platform\Data\Money;

/**
 * One line of an accepted quote. The cost price is never for customers.
 */
final readonly class AcceptedQuoteLine
{
    public function __construct(
        public ?int $catalogueItemId,
        public ?string $sku,
        public string $description,
        public string $quantity,
        public ?string $unit,
        public Money $unitPrice,
        public ?Money $costPrice,
        public ?DocumentDiscount $discount,
        public DocumentTaxRate $taxRate,
        public DocumentLineTotals $totals,
    ) {}
}
