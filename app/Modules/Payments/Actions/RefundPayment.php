<?php

namespace App\Modules\Payments\Actions;

use App\Models\User;
use App\Modules\Billing\Actions\RecordInvoiceRefunds;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Contracts\RefundsPayments;
use App\Modules\Payments\Data\RefundEntry;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Jobs\FinishRefund;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Payments\Queries\MadeRefunds;
use App\Modules\Payments\Queries\PaymentGateways;
use App\Modules\Platform\Contracts\Concerns\MoneyRules;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Gives a customer money back (DES-0023, #50): at the gateway the payment
 * came through, or noted by hand after somebody paid it back another way. At
 * most what the customer has to get back, which a credit note decides. The
 * caller authorises `refund` on the payment.
 *
 * An online refund is saved before the gateway is asked and no lock is held
 * meanwhile. When the answer does not come, it stays pending and
 * `FinishRefund` asks again with the same key, so it is never made twice.
 */
class RefundPayment
{
    use MoneyRules;

    public function __construct(
        private readonly PaymentGateways $gateways,
        private readonly MadeRefunds $madeRefunds,
        private readonly RecordInvoiceRefunds $recordInvoiceRefunds,
        private readonly SendRefundToGateway $sendRefundToGateway,
        private readonly PaymentTimeline $timeline,
        private readonly Settings $settings,
        private readonly MoneyFormatter $moneyFormatter,
    ) {}

    /**
     * @throws ValidationException keyed `payment` or by the field of the entry
     */
    public function handle(?User $actor, Payment $payment, RefundEntry $entry): PaymentRefund
    {
        $timezone = $this->settings->get(RegionalSettings::class)->timezone;
        $reference = trim((string) $entry->reference);
        $isOnline = $entry->method === PaymentMethod::Online->value;

        Validator::make([
            'amount' => $entry->amount,
            'method' => $entry->method,
            'date' => $entry->date,
            'reference' => $reference,
        ], [
            'amount' => ['required', ...$this->amountRules(Currency::of($payment->currency))],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'date' => $isOnline ? [] : ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.CarbonImmutable::now($timezone)->toDateString()],
            'reference' => ['nullable', 'string', 'max:255'],
        ], [
            'date.before_or_equal' => __('The date cannot be in the future.'),
        ])->validate();

        $amount = is_numeric($entry->amount) ? Money::of($entry->amount) : Money::zero();

        $refund = DB::transaction(function () use ($actor, $payment, $entry, $amount, $reference, $isOnline, $timezone): PaymentRefund {
            // The invoice first, as everywhere (DES-0011 "Lock order").
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($payment->invoice_id);
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $this->ensureCanBeRefunded($invoice, $payment, $amount);

            if ($isOnline) {
                $this->ensureGatewayCanRefund($payment, $amount);
            }

            $refund = PaymentRefund::query()->create([
                'payment_id' => $payment->id,
                ...($isOnline
                    ? ['gateway' => $payment->gateway, 'idempotency_key' => Str::uuid()->toString(), 'detected_at' => now()]
                    : [
                        'method' => PaymentMethod::from($entry->method),
                        'reference' => $reference === '' ? null : $reference,
                        // Noon of the day it was given back, in the time of the business.
                        'detected_at' => CarbonImmutable::parse((string) $entry->date, $timezone)->setTime(12, 0)->utc(),
                    ]),
                'amount' => $amount,
                'currency' => $payment->currency,
                'requested_by' => $actor?->id,
                // Who makes it does not have to confirm having seen it.
                'acknowledged_by' => $actor?->id,
                'acknowledged_at' => now(),
            ]);

            $this->recordInvoiceRefunds->handle($invoice, $this->madeRefunds->on($invoice));
            $this->timeline->refunded($invoice, $refund, $actor);

            if ($isOnline) {
                // Also when this process ends before the gateway answered.
                FinishRefund::dispatch($refund->id)->delay(FinishRefund::WAIT)->afterCommit();
            }

            return $refund;
        }, attempts: 3);

        if ($isOnline) {
            $refund = $this->sendRefundToGateway->now($refund);

            if ($refund->failed_at !== null) {
                throw ValidationException::withMessages(['payment' => $refund->failure_reason ?? __('The refund was not made.')]);
            }
        }

        return $refund;
    }

    /**
     * @throws ValidationException
     */
    private function ensureCanBeRefunded(Invoice $invoice, Payment $payment, Money $amount): void
    {
        if ($payment->status !== PaymentStatus::Succeeded) {
            throw ValidationException::withMessages(['payment' => __('This payment was undone, so there is nothing to give back.')]);
        }

        $due = $invoice->refundDue();
        $left = $payment->amount->minus($this->madeRefunds->of($payment));

        $refusal = match (true) {
            $due->isZero() => ['payment' => __('The customer has nothing to get back on this invoice. Issue a credit note first.')],
            $amount->isZero() => ['amount' => __('Enter an amount above zero.')],
            $amount->compare($due) > 0 => ['amount' => __('The customer has to get back :amount. Issue a credit note first to give back more.', ['amount' => $this->moneyFormatter->format($due)])],
            $amount->compare($left) > 0 => ['amount' => __('Only :amount of this payment is left to give back.', ['amount' => $this->moneyFormatter->format($left)])],
            default => null,
        };

        if ($refusal !== null) {
            throw ValidationException::withMessages($refusal);
        }
    }

    /**
     * @throws ValidationException
     */
    private function ensureGatewayCanRefund(Payment $payment, Money $amount): void
    {
        $gateway = $payment->gateway === null || $payment->external_id === null ? null : $this->gateways->find($payment->gateway);

        if (! $gateway instanceof PaymentGateway || ! $gateway instanceof RefundsPayments || ! $gateway->isAvailable()) {
            throw ValidationException::withMessages(['method' => __('This payment cannot be refunded online from here. Give the money back another way and choose how.')]);
        }

        $step = $gateway->amountStep(Currency::of($payment->currency));

        if ($amount->amount->mod($step->amount)->compare(0) !== 0) {
            throw ValidationException::withMessages(['amount' => __('The amount must be a multiple of :step.', ['step' => $this->moneyFormatter->format($step)])]);
        }
    }
}
