<?php

namespace App\Modules\Catalogue\Data;

use App\Modules\Platform\Data\Money;

/**
 * A stored line of a quote or invoice, as far as customers may see it: no
 * cost price.
 */
final readonly class PrintableLine
{
    /**
     * @param  Money  $subtotal  Quantity times unit price, before discounts
     * @param  string|null  $promotion  The promotion the discount comes from
     */
    public function __construct(
        public string $description,
        public ?string $sku,
        public string $quantity,
        public ?string $unit,
        public Money $unitPrice,
        public DocumentTaxRate $taxRate,
        public Money $subtotal,
        public Money $discount,
        public Money $net,
        public Money $tax,
        public ?string $promotion = null,
    ) {}
}
