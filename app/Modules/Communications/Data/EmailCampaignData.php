<?php

namespace App\Modules\Communications\Data;

use App\Modules\Communications\Enums\ChannelType;

/**
 * An email or SMS campaign as a user enters it (DES-0033).
 */
final readonly class EmailCampaignData
{
    /**
     * @param  string  $subject  Left out for an SMS
     * @param  array<array-key, mixed>  $filters  Of the contacts list, as its address has them
     * @param  ChannelType  $channel  Of a new campaign; a saved one keeps its own
     */
    public function __construct(
        public string $name,
        public string $subject,
        public string $body,
        public array $filters,
        public ChannelType $channel = ChannelType::Email,
    ) {}
}
