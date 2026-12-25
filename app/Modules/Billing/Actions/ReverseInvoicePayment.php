<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Data\Money;
use Illuminate\Support\Facades\DB;

/**
 * What an undone payment means for its invoice (DES-0011
 * `ReverseInvoicePayment`): the balance grows and the status goes back.
 * Reminders that were cancelled when it was paid are not planned again.
 *
 * Payments calls it with the invoice locked, inside its transaction.
 */
class ReverseInvoicePayment
{
    public function __construct(
        private readonly UpdateInvoiceBalance $updateInvoiceBalance,
        private readonly InvoiceTimeline $timeline,
    ) {}

    /**
     * @param  Money  $amount  Of the payment that was undone
     * @param  Money  $received  The sum of every payment that still counts
     */
    public function handle(Invoice $invoice, Money $amount, Money $received, string $reason, ?User $actor = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $amount, $received, $reason, $actor): Invoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            $this->updateInvoiceBalance->handle($invoice, $received);
            $this->timeline->paymentReversed($invoice, $amount, $reason, $actor);

            return $invoice;
        });
    }
}
