<?php

namespace App\Modules\Billing\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A credit note was issued on an invoice (DES-0023), so less is due than
 * before. Dispatched after the transaction commits.
 */
final readonly class InvoiceCredited
{
    use Dispatchable;

    public function __construct(
        public int $invoiceId,
        public int $creditNoteId,
        public ?int $actorId = null,
    ) {}
}
