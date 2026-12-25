<?php

namespace App\Modules\Payments\Data;

/**
 * A payment as a person entered it, before it is checked.
 */
final readonly class PaymentEntry
{
    /**
     * @param  string  $amount  A plain decimal such as `1250.50`
     * @param  string  $method  A `PaymentMethod` a person can enter
     * @param  string  $date  The day the money came, `Y-m-d`, as the business counts days
     */
    public function __construct(
        public string $amount,
        public string $method,
        public string $date,
        public ?string $reference = null,
        public ?string $note = null,
        public bool $sendReceipt = true,
    ) {}
}
