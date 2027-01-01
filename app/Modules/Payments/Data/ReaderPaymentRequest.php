<?php

namespace App\Modules\Payments\Data;

use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;

/**
 * What a provider needs to prepare a payment on a card reader.
 */
final readonly class ReaderPaymentRequest
{
    /**
     * @param  string  $description  Shown with the payment at the provider
     * @param  string  $idempotencyKey  The same for every try, so a repeat prepares no second one
     */
    public function __construct(
        public int $checkoutId,
        public int $invoiceId,
        public string $description,
        public Money $amount,
        public Currency $currency,
        public string $idempotencyKey,
    ) {}
}
