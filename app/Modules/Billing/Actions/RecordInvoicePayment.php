<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Automation\Actions\CancelScheduledActions;
use App\Modules\Billing\Data\ReceivedPayment;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Events\InvoicePaymentApplied;
use App\Modules\Billing\Jobs\SendPaymentReceipt;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Data\Money;
use Illuminate\Support\Facades\DB;

/**
 * What a new payment means for its invoice (DES-0011 `RecordInvoicePayment`,
 * #46, #48): balance and status, the timeline, no more reminders once it is
 * paid, and a receipt for the customer (A2).
 *
 * Payments calls it, because Billing does not know the payments themselves.
 * The caller has locked the invoice before it stored the payment, and is
 * still in that transaction.
 *
 * Money above the balance or for a void invoice counts too; the events make
 * `AlertAccountsOfPayment` tell accounts to give it back (V13).
 */
class RecordInvoicePayment
{
    public function __construct(
        private readonly UpdateInvoiceBalance $updateInvoiceBalance,
        private readonly CancelScheduledActions $cancelScheduledActions,
        private readonly InvoiceTimeline $timeline,
    ) {}

    /**
     * @param  int  $paymentId  The same payment never gets a second receipt
     * @param  Money  $received  The sum of every payment that counts, with this one
     * @param  User|null  $actor  Null when the customer paid online
     */
    public function handle(Invoice $invoice, int $paymentId, ReceivedPayment $payment, Money $received, ?User $actor = null, bool $sendReceipt = true): Invoice
    {
        return DB::transaction(function () use ($invoice, $paymentId, $payment, $received, $actor, $sendReceipt): Invoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $wasPaid = $invoice->status === InvoiceStatus::Paid;

            $this->updateInvoiceBalance->handle($invoice, $received, $payment->paidAt);
            $this->timeline->paymentReceived($invoice, $payment, $actor);

            $isSettled = ! $wasPaid && $invoice->status === InvoiceStatus::Paid;

            if ($isSettled) {
                $this->cancelScheduledActions->handle($invoice);
                $this->timeline->paid($invoice, $actor);
            }

            if ($sendReceipt && $invoice->status !== InvoiceStatus::Void) {
                SendPaymentReceipt::dispatch($invoice->id, $paymentId, $payment)->afterCommit();
            }

            DB::afterCommit(fn () => $isSettled
                ? InvoicePaid::dispatch($invoice->id, $paymentId, $actor?->id)
                : InvoicePaymentApplied::dispatch($invoice->id, $paymentId, $actor?->id));

            return $invoice;
        });
    }
}
