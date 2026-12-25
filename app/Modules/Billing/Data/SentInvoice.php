<?php

namespace App\Modules\Billing\Data;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Communications\Models\CustomerMessage;

/**
 * An invoice and what became of its email.
 */
final readonly class SentInvoice
{
    /**
     * @param  CustomerMessage  $message  Waiting to be sent, or `skipped` with the reason
     */
    public function __construct(
        public Invoice $invoice,
        public CustomerMessage $message,
    ) {}
}
