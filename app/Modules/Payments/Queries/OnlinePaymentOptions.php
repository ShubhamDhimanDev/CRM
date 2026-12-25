<?php

namespace App\Modules\Payments\Queries;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoiceStates;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\OnlinePaymentOption;
use App\Modules\Payments\Data\Settings\OnlinePaymentSettings;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;

/**
 * How a customer can pay an invoice online now (DES-0011 "Payments: flows",
 * V11): one entry per connected gateway, none when nothing is due or the rest
 * is too small for it. What is still being processed is not offered again.
 */
class OnlinePaymentOptions
{
    public function __construct(
        private readonly PaymentGateways $gateways,
        private readonly Settings $settings,
    ) {}

    /**
     * @return list<OnlinePaymentOption>
     */
    public function for(Invoice $invoice): array
    {
        if (! in_array($invoice->status, InvoiceStates::UNPAID, true)) {
            return [];
        }

        $options = [];
        $due = $invoice->balance_due->minus($this->processing($invoice));

        foreach ($this->gateways->available() as $gateway) {
            $option = $this->option($gateway, $due, Currency::of($invoice->currency));

            if ($option !== null) {
                $options[] = $option;
            }
        }

        return $options;
    }

    /**
     * What customers have paid but the gateway has not received yet.
     */
    public function processing(Invoice $invoice): Money
    {
        $sum = Money::zero();

        foreach (PaymentCheckout::query()->where('invoice_id', $invoice->id)->where('status', CheckoutStatus::Processing)->get(['id', 'amount']) as $checkout) {
            $sum = $sum->plus($checkout->amount);
        }

        return $sum;
    }

    private function option(PaymentGateway $gateway, Money $due, Currency $currency): ?OnlinePaymentOption
    {
        $step = $gateway->amountStep($currency);
        $maximum = $this->wholeSteps($due, $step);
        $smallest = $gateway->minimumAmount($currency);

        if ($maximum->isZero() || $maximum->isNegative() || $maximum->compare($smallest) < 0) {
            return null;
        }

        return new OnlinePaymentOption($gateway->key(), $gateway->label(), $this->minimum($gateway, $smallest, $maximum, $step), $maximum, $step);
    }

    private function minimum(PaymentGateway $gateway, Money $smallest, Money $maximum, Money $step): Money
    {
        $settings = $this->settings->get(OnlinePaymentSettings::class);

        if (! $settings->allow_partial || ! $gateway->supportsPartial()) {
            return $maximum;
        }

        $wanted = $settings->minimumPart();
        $minimum = $wanted->compare($smallest) > 0 ? $wanted : $smallest;
        $rounded = $this->wholeSteps($minimum, $step);

        if (! $rounded->equals($minimum)) {
            $rounded = $rounded->plus($step);
        }

        return $rounded->compare($maximum) < 0 ? $rounded : $maximum;
    }

    /**
     * The amount without what is left over after the last whole step.
     */
    private function wholeSteps(Money $amount, Money $step): Money
    {
        return $amount->minus(Money::of($amount->amount->mod($step->amount)));
    }
}
