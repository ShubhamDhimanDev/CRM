<?php

namespace App\Modules\Communications\Data;

use Carbon\CarbonImmutable;

/**
 * An SMS somebody sent to the business number (DES-0034).
 */
final readonly class IncomingText
{
    /**
     * @param  string  $externalId  The provider's id, the same on every delivery of it
     * @param  string  $from  In E.164 form
     * @param  int  $files  Pictures and other files that came with it, which the CRM does not show
     * @param  bool  $isOptOut  Whether the provider itself read it as a wish to get no more messages
     */
    public function __construct(
        public string $provider,
        public string $externalId,
        public string $from,
        public string $text,
        public CarbonImmutable $receivedAt,
        public int $files = 0,
        public bool $isOptOut = false,
    ) {}
}
