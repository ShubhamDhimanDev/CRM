<?php

namespace App\Modules\Payments\Queries;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Platform\Data\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * Adds up the refunds that count (DES-0023), also those a gateway has not
 * answered yet, in PHP as `ReceivedPayments` does. Ask for it while the
 * invoice is locked.
 */
class MadeRefunds
{
    public function on(Invoice $invoice): Money
    {
        return $this->sum(PaymentRefund::query()->whereHas('payment', fn (Builder $payments): Builder => $payments
            ->where('invoice_id', $invoice->id)
            ->where('status', PaymentStatus::Succeeded)));
    }

    public function of(Payment $payment): Money
    {
        return $this->sum(PaymentRefund::query()->where('payment_id', $payment->id));
    }

    /**
     * @param  Builder<PaymentRefund>  $refunds
     */
    private function sum(Builder $refunds): Money
    {
        return $refunds->whereNull('failed_at')->get(['id', 'amount'])
            ->reduce(fn (Money $sum, PaymentRefund $refund): Money => $sum->plus($refund->amount), Money::zero());
    }
}
