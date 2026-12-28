<?php

namespace App\Modules\Billing\Data;

use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Platform\Data\Money;

/**
 * Checked amounts of a credit note with the tax in them, ready to store or to
 * show.
 */
final readonly class PricedCreditNote
{
    /**
     * @param  list<array{line: InvoiceLine, net: Money, tax: Money, total: Money}>  $lines  In the order of the invoice
     */
    public function __construct(
        public array $lines,
        public Money $net,
        public Money $tax,
        public Money $total,
    ) {}
}
