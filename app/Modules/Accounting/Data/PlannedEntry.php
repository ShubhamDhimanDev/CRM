<?php

namespace App\Modules\Accounting\Data;

use App\Modules\Accounting\Enums\LinkType;
use App\Modules\Platform\Data\Money;

/**
 * An allocation, payment or refund that should be in the books.
 */
final readonly class PlannedEntry
{
    /**
     * @param  int  $recordId  The payment, the refund, or for an allocation the credit note
     * @param  int  $creditNoteId  Of an allocation or refund; 0 for a payment
     */
    public function __construct(
        public LinkType $type,
        public int $recordId,
        public int $creditNoteId,
        public Money $amount,
    ) {}
}
