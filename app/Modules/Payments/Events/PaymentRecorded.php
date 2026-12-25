<?php

namespace App\Modules\Payments\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A payment on an invoice was recorded (DES-0011 "Events"), dispatched after
 * the transaction commits.
 */
final readonly class PaymentRecorded
{
    use Dispatchable;

    public function __construct(
        public int $paymentId,
        public ?int $actorId = null,
    ) {}
}
