<?php

namespace App\Modules\Billing\Data;

use App\Modules\Platform\Data\Money;
use DateTimeInterface;

/**
 * A payment as its receipt names it. Billing does not know the Payments
 * module, so whoever records a payment passes these details.
 */
final readonly class ReceivedPayment
{
    /**
     * @param  string  $method  As the customer reads it, for example "Bank transfer"
     */
    public function __construct(
        public Money $amount,
        public DateTimeInterface $paidAt,
        public string $method,
        public ?string $reference = null,
    ) {}
}
