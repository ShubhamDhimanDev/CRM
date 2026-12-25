<?php

namespace App\Modules\Payments\Queries;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\Payment;
use App\Modules\Platform\Data\Money;

/**
 * Adds up the payments that count on an invoice (DES-0011 "`amount_paid`
 * recomputation"): in PHP, because a sum in SQL is not exact on every
 * database. Ask for it while the invoice is locked.
 */
class ReceivedPayments
{
    public function on(Invoice $invoice): Money
    {
        $sum = Money::zero();

        foreach (Payment::query()->where('invoice_id', $invoice->id)->where('status', PaymentStatus::Succeeded)->get(['id', 'amount']) as $payment) {
            $sum = $sum->plus($payment->amount);
        }

        return $sum;
    }
}
