<?php

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An unpaid invoice is past its due date (DES-0011 "Events"), dispatched once
 * per invoice after the transaction commits.
 */
final readonly class InvoiceOverdue
{
    use Dispatchable;

    public function __construct(public int $invoiceId) {}
}
