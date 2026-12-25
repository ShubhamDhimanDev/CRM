<?php

namespace App\Modules\Payments\Contracts;

use RuntimeException;

/**
 * Thrown by a `PaymentGateway` that could not prepare its payment page.
 * Nothing was charged. The message is for logs, not for the customer.
 */
final class CheckoutNotStarted extends RuntimeException
{
    /**
     * @param  bool  $isAmountRefused  Whether another amount may work
     */
    public function __construct(string $message, public readonly bool $isAmountRefused = false)
    {
        parent::__construct($message);
    }
}
