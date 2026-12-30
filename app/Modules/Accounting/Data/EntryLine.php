<?php

namespace App\Modules\Accounting\Data;

use App\Modules\Platform\Data\Money;

/**
 * One line of an invoice or credit note, after discounts.
 */
final readonly class EntryLine
{
    /**
     * @param  numeric-string  $quantity
     * @param  Money  $net  Without tax
     * @param  string  $taxRate  The tax rate at the accounting system
     */
    public function __construct(
        public string $description,
        public string $quantity,
        public Money $net,
        public Money $tax,
        public string $account,
        public string $taxRate,
    ) {}
}
