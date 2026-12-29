<?php

namespace App\Modules\Communications\Data;

/**
 * What laws against spam ask for under a follow-up email (DES-0025): who sent
 * it, how to reach them, and a way out.
 */
final readonly class MarketingFooter
{
    /**
     * @param  string  $sender  Name, address and contact details on one line
     */
    public function __construct(
        public string $sender,
        public string $unsubscribeUrl,
    ) {}
}
