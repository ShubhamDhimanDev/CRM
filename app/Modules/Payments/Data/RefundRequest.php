<?php

namespace App\Modules\Payments\Data;

use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;

/**
 * What a gateway needs to give money back.
 */
final readonly class RefundRequest
{
    /**
     * @param  string  $paymentExternalId  The provider's id of the payment
     * @param  string  $reference  The CRM's own id of the refund; the provider's webhook brings it back
     * @param  string  $idempotencyKey  The same for every try of this refund
     * @param  bool  $userIsWaiting  Whether somebody waits for the answer
     */
    public function __construct(
        public string $paymentExternalId,
        public Money $amount,
        public Currency $currency,
        public string $reference,
        public string $idempotencyKey,
        public bool $userIsWaiting,
    ) {}
}
