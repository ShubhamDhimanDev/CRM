<?php

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A payment was added to an invoice without settling it (DES-0011 "Events"):
 * a part, or money for an invoice that was already paid or is void.
 * Dispatched after the transaction commits.
 */
final readonly class InvoicePaymentApplied
{
    use Dispatchable;

    public function __construct(
        public int $invoiceId,
        public int $paymentId,
        public ?int $actorId = null,
    ) {}
}
