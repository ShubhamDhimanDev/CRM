<?php

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A payment settled an invoice in full (DES-0011 "Events"), dispatched after
 * the transaction commits.
 */
final readonly class InvoicePaid
{
    use Dispatchable;

    public function __construct(
        public int $invoiceId,
        public int $paymentId,
        public ?int $actorId = null,
    ) {}
}
