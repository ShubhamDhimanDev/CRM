<?php

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The customer opened an invoice for the first time (DES-0011 "Events"),
 * dispatched after the transaction commits.
 */
final readonly class InvoiceViewed
{
    use Dispatchable;

    public function __construct(public int $invoiceId) {}
}
