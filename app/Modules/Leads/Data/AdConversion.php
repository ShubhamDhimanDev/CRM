<?php

namespace App\Modules\Leads\Data;

use App\Modules\Leads\Enums\AdConversionEvent;
use Carbon\CarbonImmutable;

/**
 * What happened to a deal, and what an ad platform needs to know which of its
 * ads brought it in (DES-0036, #10). The adapter hashes the contact's details
 * before they leave the CRM.
 */
final readonly class AdConversion
{
    /**
     * @param  string  $id  The same each time it is sent, so that the platform counts it once
     * @param  CarbonImmutable  $capturedAt  When the lead came in
     * @param  string|null  $platform  The ad platform whose own form brought the lead in, such as `meta`
     * @param  string|null  $platformLeadId  Its id of that lead
     * @param  array<string, string>  $clickIds  By name, such as `fbclid`
     * @param  string|null  $phone  In E.164
     * @param  string|null  $value  A plain decimal, only for a purchase
     * @param  string|null  $currency  ISO 4217
     */
    public function __construct(
        public string $id,
        public AdConversionEvent $event,
        public CarbonImmutable $occurredAt,
        public CarbonImmutable $capturedAt,
        public ?string $platform = null,
        public ?string $platformLeadId = null,
        public array $clickIds = [],
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $value = null,
        public ?string $currency = null,
    ) {}
}
