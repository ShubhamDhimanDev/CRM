<?php

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An invoice was voided (DES-0011 "Events"), dispatched after the transaction
 * commits.
 */
final readonly class InvoiceVoided
{
    use Dispatchable;

    public function __construct(
        public int $invoiceId,
        public ?int $actorId = null,
    ) {}
}
