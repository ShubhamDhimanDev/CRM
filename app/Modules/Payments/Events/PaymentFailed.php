<?php

namespace App\Modules\Payments\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An online payment did not go through after the customer completed the page,
 * for example a direct debit (DES-0011 "Events"), dispatched after the
 * transaction commits. No payment is stored.
 */
final readonly class PaymentFailed
{
    use Dispatchable;

    public function __construct(public int $checkoutId) {}
}
