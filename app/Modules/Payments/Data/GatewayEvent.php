<?php

namespace App\Modules\Payments\Data;

use App\Modules\Payments\Enums\GatewayEventType;
use App\Modules\Platform\Data\Money;
use Carbon\CarbonImmutable;

/**
 * Something that happened at a payment gateway, in words every gateway
 * shares (DES-0011 "Payments: gateway contract"). The adapter has checked
 * that the gateway really sent it.
 */
final readonly class GatewayEvent
{
    /**
     * @param  string|null  $checkoutExternalId  For everything about a checkout
     * @param  string|null  $paymentExternalId  For a payment that succeeded and for refunds
     * @param  string|null  $refundExternalId  For refunds
     * @param  string|null  $refundReference  The CRM's own id of a refund it asked for (`RefundRequest::$reference`)
     * @param  Money|null  $amount  What was paid or refunded
     * @param  string|null  $currency  Of the amount, an upper-case ISO 4217 code
     * @param  string|null  $failureReason  Why a payment on a card reader failed, in words for the staff
     */
    public function __construct(
        public string $gateway,
        public GatewayEventType $type,
        public CarbonImmutable $occurredAt,
        public ?string $checkoutExternalId = null,
        public ?string $paymentExternalId = null,
        public ?string $refundExternalId = null,
        public ?Money $amount = null,
        public ?string $currency = null,
        public ?string $refundReference = null,
        public ?string $failureReason = null,
    ) {}
}
