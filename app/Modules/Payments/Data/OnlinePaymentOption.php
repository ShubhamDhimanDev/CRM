<?php

namespace App\Modules\Payments\Data;

use App\Modules\Platform\Data\Money;

/**
 * One way to pay an invoice online now, with the amounts it takes.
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

    public function allowsPart(): bool
    {
        return ! $this->minimum->equals($this->maximum);
    }

    public function isMultipleOfStep(Money $amount): bool
    {
        return $amount->amount->mod($this->step->amount)->compare(0) === 0;
    }
}
