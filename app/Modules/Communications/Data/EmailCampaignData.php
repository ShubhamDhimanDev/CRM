<?php

namespace App\Modules\Communications\Data;

/**
 * An email campaign as a user enters it (DES-0033).
 */
final readonly class EmailCampaignData
{
    /**
     * @param  array<array-key, mixed>  $filters  Of the contacts list, as its address has them
     */
    public function __construct(
        public string $name,
        public string $subject,
        public string $body,
        public array $filters,
    ) {}
}
