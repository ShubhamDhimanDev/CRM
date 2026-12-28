<?php

namespace App\Modules\Billing\Data;

use App\Modules\Billing\Models\CreditNote;
use App\Modules\Communications\Models\CustomerMessage;

/**
 * A credit note and what became of its email.
 */
final readonly class SentCreditNote
{
    /**
     * @param  CustomerMessage  $message  Waiting to be sent, or `skipped` with the reason
     */
    public function __construct(
        public CreditNote $creditNote,
        public CustomerMessage $message,
    ) {}
}
