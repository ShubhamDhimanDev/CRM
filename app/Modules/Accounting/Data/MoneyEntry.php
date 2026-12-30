<?php

namespace App\Modules\Accounting\Data;

use App\Modules\Platform\Data\Money;

/**
 * Money that is received, given back or set against an invoice.
 */
final readonly class MoneyEntry
{
    /**
     * @param  string  $date  `Y-m-d`
     * @param  string  $reference  The CRM's own, by which it is found again
     * @param  string|null  $account  Where the money arrives or leaves; null for an allocation
     */
    public function __construct(
        public Money $amount,
        public string $date,
        public string $reference = '',
        public ?string $account = null,
    ) {}
}
