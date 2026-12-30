<?php

namespace App\Modules\Accounting\Data;

use App\Modules\Platform\Data\Money;

final readonly class CreditNoteEntry
{
    /**
     * @param  string  $reference  Names the invoice, and shows that the CRM made it
     * @param  string  $issueDate  `Y-m-d`
     * @param  list<EntryLine>  $lines
     */
    public function __construct(
        public string $number,
        public string $reference,
        public string $issueDate,
        public string $currency,
        public Money $total,
        public array $lines,
    ) {}
}
