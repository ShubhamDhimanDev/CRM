<?php

namespace App\Modules\Payments\Data;

use Carbon\CarbonImmutable;

/**
 * A payment page a gateway prepared.
 */
final readonly class CheckoutSession
{
    /**
     * @param  string  $externalId  The gateway's id of it
     * @param  string  $redirectUrl  Where the customer pays
     */
    public function __construct(
        public string $externalId,
        public string $redirectUrl,
        public ?CarbonImmutable $expiresAt = null,
    ) {}
}
