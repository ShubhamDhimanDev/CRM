<?php

namespace App\Modules\Payments\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A payment entered by mistake was undone (DES-0011 "Events"), dispatched
 * after the transaction commits.
 */
final readonly class PaymentReversed
{
    use Dispatchable;

    public function __construct(
        public int $paymentId,
        public ?int $actorId = null,
    ) {}
}
