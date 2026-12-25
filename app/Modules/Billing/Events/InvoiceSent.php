<?php

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The first email with an issued invoice is on its way to the customer
 * (DES-0011 "Events"), dispatched after the transaction commits.
 */
final readonly class InvoiceSent
{
    use Dispatchable;

    /**
     * @param  int|null  $actorId  Null when the CRM sent it by itself
     */
    public function __construct(
        public int $invoiceId,
        public ?int $actorId = null,
    ) {}
}
