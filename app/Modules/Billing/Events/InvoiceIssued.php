<?php

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An invoice got its number and dates (DES-0011 "Events"), dispatched after
 * the transaction commits. Its PDF may still be missing;
 * `Actions\StoreInvoicePdf` gives it.
 */
final readonly class InvoiceIssued
{
    use Dispatchable;

    /**
     * @param  int|null  $actorId  Null when the CRM issued it by itself
     */
    public function __construct(
        public int $invoiceId,
        public ?int $actorId = null,
    ) {}
}
