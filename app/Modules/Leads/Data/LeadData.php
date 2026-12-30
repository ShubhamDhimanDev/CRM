<?php

namespace App\Modules\Leads\Data;

use App\Modules\Contacts\Data\ContactData;
use App\Modules\Pipelines\Enums\DealPriority;

/**
 * What an inbound lead says, already mapped from the source's own field
 * names (DES-0007 "Lead capture"): who it is, the deal's details, the
 * message and how it arrived.
 */
final readonly class LeadData
{
    /**
     * @param  int|null  $contactId  A contact chosen by hand; null matches or creates one from `$contact`
     * @param  int|null  $pipelineId  Null means the source's pipeline, else the default pipeline
     * @param  array<string, mixed>  $customFields  The deal's custom field values, keyed by field key
     * @param  list<string>  $tags
     * @param  bool  $appliesAssignmentRules  Whether the rules choose the owner of a lead entered by hand; they always do for other leads
     * @param  int|null  $ownerId  The owner of a new deal and a new contact, instead of the assignment rules
     * @param  list<int>  $productIds  Catalogue items chosen in the product finder
     * @param  list<string>  $productNames  Products the source names, by SKU or name
     * @param  string|null  $marketingConsent  The text the customer agreed to when they asked for marketing emails; null when they did not
     * @param  string|null  $smsConsent  The same for marketing SMS
     */
    public function __construct(
        public ContactData $contact = new ContactData,
        public ?int $contactId = null,
        public string $title = '',
        public ?string $value = null,
        public DealPriority $priority = DealPriority::Normal,
        public ?int $pipelineId = null,
        public ?int $stageId = null,
        public array $customFields = [],
        public array $tags = [],
        public ?string $message = null,
        public AttributionData $attribution = new AttributionData,
        public bool $appliesAssignmentRules = false,
        public ?int $ownerId = null,
        public array $productIds = [],
        public array $productNames = [],
        public ?string $marketingConsent = null,
        public ?string $smsConsent = null,
    ) {}
}
