<?php

namespace App\Modules\Leads\Data;

/**
 * What an administrator sets on a lead source (DES-0007 K18). Everything
 * from `$requiresCaptcha` on counts for form sources only.
 */
final readonly class LeadSourceData
{
    /**
     * @param  int|null  $pipelineId  Null means the default pipeline
     * @param  list<FormFieldDefinition>  $fields  In the order the form shows them
     * @param  list<string>  $defaultTags
     * @param  string|null  $defaultChannel  Key of `leads.channels`, for leads that say nothing about how they arrived
     * @param  string|null  $honeypot  Null means `FormOptions::DEFAULT_HONEYPOT`
     * @param  string|null  $consentText  Null means `FormOptions::DEFAULT_CONSENT_TEXT`
     * @param  list<string>  $allowedOrigins  Websites that may use the form, such as `https://www.example.com`
     */
    public function __construct(
        public string $name,
        public ?int $pipelineId = null,
        public array $fields = [],
        public array $defaultTags = [],
        public ?string $defaultChannel = null,
        public bool $requiresCaptcha = false,
        public ?string $honeypot = null,
        public array $allowedOrigins = [],
        public ?string $successUrl = null,
        public ?string $submitLabel = null,
        public bool $keepsUnfinished = false,
        public ?string $consentText = null,
    ) {}
}
