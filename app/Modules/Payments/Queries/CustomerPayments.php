<?php

namespace App\Modules\Payments\Queries;

use App\Modules\Billing\Contracts\InvoicePaymentOptions;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Actions\ConfirmReturn;
use App\Modules\Payments\Data\OnlinePaymentOption;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Payments\PaymentsModule;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;

/**
 * The payments of an invoice as its customer sees them, and how the rest can
 * be paid online. Refunds are those made at the provider; they do not change
 * what is due (DES-0011 V7).
 */
class CustomerPayments implements InvoicePaymentOptions
{
    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly OnlinePaymentOptions $options,
        private readonly ConfirmReturn $confirmReturn,
        private readonly MoneyFormatter $money,
        private readonly Settings $settings,
    ) {}

    public function forCustomer(Invoice $invoice, ?int $checkoutId): ?array
    {
        if (! $this->modules->isEnabled(PaymentsModule::key())) {
            return null;
        }

        // First, because a gateway can take the money only when the customer comes back.
        $checkout = $checkoutId === null ? null : $this->checkout($invoice, $checkoutId);
        $invoice->refresh();

        $payments = Payment::query()
            ->where('invoice_id', $invoice->id)
            ->where('status', PaymentStatus::Succeeded)
            ->with('refunds')
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get();
        $refunds = $payments
            ->flatMap(fn (Payment $payment): array => $payment->refunds->all())
            ->filter(fn (PaymentRefund $refund): bool => $refund->failed_at === null);

        $refunded = $refunds->reduce(fn (Money $sum, PaymentRefund $refund): Money => $sum->plus($refund->amount), Money::zero());
        $isRefunded = ! $refunded->isZero() && $refunded->compare($invoice->amount_paid) >= 0;
        $processing = $this->options->processing($invoice);

        return [
            'received' => array_values($payments->map(fn (Payment $payment): array => [
                'date' => $this->day($payment->paid_at),
                'method' => __($payment->method->label()),
                'amount' => $this->money->format($payment->amount),
            ])->all()),
            'refunds' => array_values($refunds->map(fn (PaymentRefund $refund): array => [
                'date' => $this->day($refund->detected_at),
                'amount' => $this->money->format($refund->amount),
            ])->all()),
            'isRefunded' => $isRefunded,
            'processing' => $processing->isZero() ? null : $this->money->format($processing),
            'checkout' => $checkout,
            // Whoever got everything back talks to the business before paying again.
            'options' => $isRefunded ? [] : array_map(fn (OnlinePaymentOption $option): array => $this->option($option, $invoice), $this->options->for($invoice)),
        ];
    }

    /**
     * @return array{state: string, amount: string}|null
     */
    private function checkout(Invoice $invoice, int $id): ?array
    {
        $checkout = PaymentCheckout::query()->where('invoice_id', $invoice->id)->find($id);

        if ($checkout === null) {
            return null;
        }

        $state = match ($this->confirmReturn->handle($checkout)->status) {
            CheckoutStatus::Pending, CheckoutStatus::Open => 'confirming',
            CheckoutStatus::Processing => 'processing',
            CheckoutStatus::Completed => 'received',
            CheckoutStatus::Failed => 'failed',
            CheckoutStatus::Expired => null,
        };

        return $state === null ? null : ['state' => $state, 'amount' => $this->money->format($checkout->amount)];
    }

    /**
     * @return array{gateway: string, label: string, minimum: string, maximum: string, minimumText: string, maximumText: string, allowsPart: bool}
     */
    private function option(OnlinePaymentOption $option, Invoice $invoice): array
    {
        $decimals = Currency::of($invoice->currency)->minorUnits();

        return [
            'gateway' => $option->gateway,
            'label' => $option->label,
            'minimum' => $option->minimum->toDecimalString($decimals),
            'maximum' => $option->maximum->toDecimalString($decimals),
            'minimumText' => $this->money->format($option->minimum),
            'maximumText' => $this->money->format($option->maximum),
            'allowsPart' => $option->allowsPart(),
        ];
    }

    /**
     * The day at the business, the way it writes dates.
     */
    private function day(CarbonImmutable $moment): string
    {
        $regional = $this->settings->get(RegionalSettings::class);

        return $moment->setTimezone($regional->timezone)->format($regional->date_format->phpFormat());
    }
}
