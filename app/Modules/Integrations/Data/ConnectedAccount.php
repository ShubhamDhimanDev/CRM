<?php

namespace App\Modules\Integrations\Data;

use Carbon\CarbonImmutable;

/**
 * A chosen account that is ready to use: what the connection stores.
 */
final readonly class ConnectedAccount
{
    /**
     * @param  Credentials  $credentials  The tokens of this account, and nothing the connection does not need
     * @param  CarbonImmutable|null  $expiresAt  When the token stops working; null when it does not
     */
    public function __construct(
        public ProviderAccount $account,
        public Credentials $credentials,
        public ?CarbonImmutable $expiresAt = null,
    ) {}
}
