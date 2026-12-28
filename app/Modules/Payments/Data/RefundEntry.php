<?php

namespace App\Modules\Payments\Data;

/**
 * A refund as a person entered it, before it is checked.
 */
final readonly class RefundEntry
{
    /**
     * @param  string  $amount  A plain decimal such as `27.50`
     * @param  string  $method  A `PaymentMethod`; `online` gives it back at the gateway
     * @param  string|null  $date  `Y-m-d`, the day it was given back; not for `online`
     * @param  string|null  $reference  Finds the refund at the bank
     */
    public function __construct(
        public string $amount,
        public string $method,
        public ?string $date = null,
        public ?string $reference = null,
    ) {}
}
