<?php

namespace App\Modules\Payments\Actions;

use App\Models\User;
use App\Modules\Billing\Actions\RecordInvoicePayment;
use App\Modules\Billing\Data\ReceivedPayment;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Events\PaymentRecorded;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Queries\ReceivedPayments;
use Illuminate\Support\Facades\DB;

/**
 * Counts a payment that was just stored towards its invoice, for payments by
 * hand and from a gateway alike. The caller has locked the invoice before it
 * stored the payment (DES-0011 "Invoice before payment") and is still in that
 * transaction.
 */
class ApplyPayment
{
    public function __construct(
        private readonly ReceivedPayments $receivedPayments,
        private readonly RecordInvoicePayment $recordInvoicePayment,
    ) {}

    /**
     * @param  User|null  $actor  Null when the customer paid online
     */
    public function handle(Payment $payment, Invoice $invoice, ?User $actor = null, bool $sendReceipt = true): Invoice
    {
        $invoice = $this->recordInvoicePayment->handle(
            $invoice,
            $payment->id,
            new ReceivedPayment($payment->amount, $payment->paid_at, __($payment->method->label()), $payment->reference),
            $this->receivedPayments->on($invoice),
            $actor,
            $sendReceipt,
        );

        DB::afterCommit(fn () => PaymentRecorded::dispatch($payment->id, $actor?->id));

        return $invoice;
    }
}
