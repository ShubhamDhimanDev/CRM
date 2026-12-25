<?php

namespace App\Modules\Payments\Data;

use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;

/**
 * What a gateway needs to prepare its payment page.
 */
final readonly class CheckoutRequest
{
    /**
     * @param  string  $description  What the customer reads they are paying
     * @param  string  $idempotencyKey  The same for every try of this checkout, so a repeat starts no second one
     */
    public function __construct(
        public int $checkoutId,
        public int $invoiceId,
        public string $description,
        public Money $amount,
        public Currency $currency,
        public ?string $customerEmail,
        public string $successUrl,
        public string $cancelUrl,
        public string $idempotencyKey,
    ) {}
}
