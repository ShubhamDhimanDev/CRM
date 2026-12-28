<?php

namespace App\Modules\Payments\Actions;

use App\Models\User;
use App\Modules\Billing\Actions\ReverseInvoicePayment;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Events\PaymentReversed;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Queries\MadeRefunds;
use App\Modules\Payments\Queries\ReceivedPayments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Undoes a payment a person entered by mistake (DES-0011 V7). It stays in the
 * list as reversed and no longer counts. Money that came online is refunded
 * instead (`RefundPayment`). The caller authorises `reverse` on the
 * payment.
 */
class ReversePayment
{
    public const int REASON_MAX = 255;

    public function __construct(
        private readonly ReceivedPayments $receivedPayments,
        private readonly MadeRefunds $madeRefunds,
        private readonly ReverseInvoicePayment $reverseInvoicePayment,
    ) {}

    /**
     * @throws ValidationException keyed `payment` or `reason`
     */
    public function handle(?User $actor, Payment $payment, string $reason): Payment
    {
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:'.self::REASON_MAX]])->validate();

        return DB::transaction(function () use ($actor, $payment, $reason): Payment {
            // The invoice first, as everywhere (DES-0011 "Lock order").
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($payment->invoice_id);
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            $refusal = match (true) {
                $payment->method === PaymentMethod::Online => __('An online payment cannot be undone here. Refund it instead.'),
                $payment->status !== PaymentStatus::Succeeded => __('This payment is already undone.'),
                ! $this->madeRefunds->of($payment)->isZero() => __('Money was given back on this payment, so it cannot be undone.'),
                default => null,
            };

            if ($refusal !== null) {
                throw ValidationException::withMessages(['payment' => $refusal]);
            }

            $payment->fill([
                'status' => PaymentStatus::Reversed,
                'reversed_at' => now(),
                'reversed_by' => $actor?->id,
                'reverse_reason' => $reason,
            ])->save();

            $this->reverseInvoicePayment->handle($invoice, $payment->amount, $this->receivedPayments->on($invoice), $reason, $actor);

            DB::afterCommit(fn () => PaymentReversed::dispatch($payment->id, $actor?->id));

            return $payment;
        }, attempts: 3);
    }
}
