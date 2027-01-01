<?php

namespace App\Modules\Payments\Data;

use App\Modules\Platform\Data\Money;

/**
 * One way to pay an invoice by card now, online or on a card reader, with the
 * amounts it takes.
 */
final readonly class OnlinePaymentOption
{
    /**
     * @param  string  $gateway  The key of the gateway
     * @param  Money  $minimum  The smallest amount; the same as the largest when only that can be paid
     * @param  Money  $maximum  What is due, as far as the gateway can take it
     * @param  Money  $step  Every amount is a multiple of this
     */
    public function __construct(
        public string $gateway,
        public string $label,
        public Money $minimum,
        public Money $maximum,
        public Money $step,
    ) {}

    /**
     * The amount without what is left over after the last whole step.
     */
    public static function wholeSteps(Money $amount, Money $step): Money
    {
        return $amount->minus(Money::of($amount->amount->mod($step->amount)));
    }

    public function allowsPart(): bool
    {
        return ! $this->minimum->equals($this->maximum);
    }

    public function isMultipleOfStep(Money $amount): bool
    {
        return $amount->amount->mod($this->step->amount)->compare(0) === 0;
    }
}
