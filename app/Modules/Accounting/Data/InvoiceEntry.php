<?php

namespace App\Modules\Accounting\Data;

use App\Modules\Platform\Data\Money;

final readonly class InvoiceEntry
{
    /**
     * @param  string  $url  The invoice in the CRM, which also shows that the CRM made it
     * @param  string  $issueDate  `Y-m-d`
     * @param  string  $dueDate  `Y-m-d`
     * @param  list<EntryLine>  $lines
     */
    public function __construct(
        public string $number,
        public string $reference,
        public string $url,
        public string $issueDate,
        public string $dueDate,
        public string $currency,
        public Money $total,
        public array $lines,
    ) {}
}
