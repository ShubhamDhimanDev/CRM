<?php

namespace App\Modules\Leads\Queries;

use App\Modules\Leads\Data\FieldTargets;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\CustomFields;

/**
 * The places a form field can go, with their names and in groups, for the
 * field map on the admin page (DES-0007 K18).
 */
class FieldTargetOptions
{
    private const array CONTACT = [
        'contact.first_name' => 'First name',
        'contact.last_name' => 'Last name',
        'contact.email' => 'Email',
        'contact.phone' => 'Phone',
        'contact.address_line1' => 'Address',
        'contact.address_line2' => 'Address, second line',
        'contact.locality' => 'Town or suburb',
        'contact.region' => 'State or region',
        'contact.postcode' => 'Postcode',
        'contact.country_code' => 'Country code',
    ];

    private const array ATTRIBUTION = [
        'utm_source' => 'Campaign source (utm_source)',
        'utm_medium' => 'Campaign medium (utm_medium)',
        'utm_campaign' => 'Campaign (utm_campaign)',
        'utm_term' => 'Campaign term (utm_term)',
        'utm_content' => 'Campaign content (utm_content)',
        'referrer' => 'Page the visitor came from',
        'landing_page' => 'Page the visitor arrived on',
        'campaign_id' => 'Ad campaign ID',
        'adset_id' => 'Ad set ID',
        'ad_id' => 'Ad ID',
        'form_external_id' => 'Ad form ID',
        'campaign_name' => 'Ad campaign name',
        'adset_name' => 'Ad set name',
        'ad_name' => 'Ad name',
        'form_name' => 'Ad form name',
        'postcode' => 'Postcode for the service area',
        'locality' => 'Town or suburb for the service area',
    ];

    public function __construct(private readonly CustomFields $customFields) {}

    /**
     * @param  array<array-key, string>  $current  Targets in use, which stay in the list when their custom field is archived
     * @return list<array{label: string, options: list<array{value: string, label: string}>}>
     */
    public function groups(array $current = []): array
    {
        $deal = [
            ['value' => FieldTargets::MESSAGE, 'label' => __('Message')],
            ['value' => FieldTargets::DEAL_TITLE, 'label' => __('Title')],
            ['value' => FieldTargets::PRODUCT, 'label' => __('Product they want (SKU or name)')],
        ];

        foreach ($this->customFields->definitions(Deal::ALIAS, withArchived: true) as $field) {
            $target = FieldTargets::CUSTOM_FIELD_PREFIX.$field->key;

            if (! $field->isArchived()) {
                $deal[] = ['value' => $target, 'label' => $field->label];
            } elseif (in_array($target, $current, true)) {
                $deal[] = ['value' => $target, 'label' => __(':field (archived)', ['field' => $field->label])];
            }
        }

        $contact = [];

        foreach (FieldTargets::CONTACT as $target) {
            $contact[] = ['value' => $target, 'label' => __(self::CONTACT[$target])];
        }

        $contact[] = ['value' => FieldTargets::MARKETING_CONSENT, 'label' => __('Agrees to marketing emails (tick box)')];
        $contact[] = ['value' => FieldTargets::SMS_CONSENT, 'label' => __('Agrees to marketing SMS (tick box)')];
        $attribution = [];

        foreach ([...FieldTargets::AUTOMATIC_ATTRIBUTION, ...FieldTargets::MAPPED_ATTRIBUTION, ...FieldTargets::CLICK_IDS] as $name) {
            $attribution[] = [
                'value' => FieldTargets::ATTRIBUTION_PREFIX.$name,
                'label' => isset(self::ATTRIBUTION[$name]) ? __(self::ATTRIBUTION[$name]) : __('Click ID (:name)', ['name' => $name]),
            ];
        }

        return [
            ['label' => __('Contact'), 'options' => $contact],
            ['label' => __('Deal'), 'options' => $deal],
            ['label' => __('Where the lead came from'), 'options' => $attribution],
        ];
    }
}
