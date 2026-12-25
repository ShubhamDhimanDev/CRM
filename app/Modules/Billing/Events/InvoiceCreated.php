<?php

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An invoice draft was made, by hand or by the CRM (DES-0011 "Events"),
 * dispatched after the transaction commits.
 */
final readonly class InvoiceCreated
{
    use Dispatchable;

    /**
     * @param  int|null  $actorId  Null when the CRM made it by itself
     */
    public function __construct(
        public int $invoiceId,
        public ?int $actorId = null,
    ) {}
}
