<?php

namespace App\Modules\Catalogue\Data;

use App\Modules\Platform\Data\Money;

/**
 * The amounts of one line, each in whole minor units; `net` plus `tax` is
 * `total`.
 */
final readonly class DocumentLineTotals
{
    /**
     * @param  Money  $subtotal  Quantity times unit price, before discounts
     * @param  Money  $discount  The line's own discount
     * @param  Money  $documentDiscountShare  The line's part of the document discount
     */
    public function __construct(
        public Money $subtotal,
        public Money $discount,
        public Money $documentDiscountShare,
        public Money $net,
        public Money $tax,
        public Money $total,
    ) {}
}
