<?php

namespace App\Modules\Payments\Enums;

/**
 * What a payment gateway can report (DES-0011 "Payments: gateway contract").
 */
enum GatewayEventType: string
{
    case PaymentSucceeded = 'payment_succeeded';

    /**
     * The customer is done, and the money comes later or not at all.
     */
    case PaymentPending = 'payment_pending';

    case PaymentFailed = 'payment_failed';
    case CheckoutExpired = 'checkout_expired';
    case RefundDetected = 'refund_detected';

    /**
     * The money of a refund came back to the business.
     */
    case RefundFailed = 'refund_failed';
}
