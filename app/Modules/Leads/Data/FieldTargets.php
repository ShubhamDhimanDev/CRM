<?php

namespace App\Modules\Leads\Data;

use Illuminate\Support\Str;

/**
 * Where a form field can go: the values of `lead_sources.field_map`
 * (DES-0007 "Leads"). Custom fields of the deal are `cf.<key>`.
 */
final class FieldTargets
{
    public const string MESSAGE = 'message';

    public const string DEAL_TITLE = 'deal.title';

    /** A product of the catalogue, by its SKU or name (DES-0032). */
    public const string PRODUCT = 'product';

    /** The box a visitor ticks to get marketing emails (DES-0033). */
    public const string MARKETING_CONSENT = 'marketing.consent';

    /** The box a visitor ticks to get marketing SMS (DES-0034). */
    public const string SMS_CONSENT = 'marketing.sms_consent';

    public const string CUSTOM_FIELD_PREFIX = 'cf.';

    public const string ATTRIBUTION_PREFIX = 'attribution.';

    /** Contact columns. */
    public const array CONTACT = [
        'contact.first_name',
        'contact.last_name',
        'contact.email',
        'contact.phone',
        'contact.address_line1',
        'contact.address_line2',
        'contact.locality',
        'contact.region',
        'contact.postcode',
        'contact.country_code',
    ];

    /** Attribution details taken over by their own name when no field is mapped to them. */
    public const array AUTOMATIC_ATTRIBUTION = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'referrer', 'landing_page'];

    /** Attribution details that need a mapped field. */
    public const array MAPPED_ATTRIBUTION = ['campaign_id', 'adset_id', 'ad_id', 'form_external_id', 'campaign_name', 'adset_name', 'ad_name', 'form_name', 'postcode', 'locality'];

    /** The click ids ad platforms add to a link, taken over by their own name. */
    public const array CLICK_IDS = ['gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid', 'ctwa_clid', 'ttclid', 'twclid', 'li_fat_id', 'epik', 'rdt_cid'];

    /**
     * Every target except the custom fields.
     *
     * @return list<string>
     */
    public static function fixed(): array
    {
        return [
            ...self::CONTACT,
            self::MARKETING_CONSENT,
            self::SMS_CONSENT,
            self::DEAL_TITLE,
            self::MESSAGE,
            self::PRODUCT,
            ...array_map(
                fn (string $name): string => self::ATTRIBUTION_PREFIX.$name,
                [...self::AUTOMATIC_ATTRIBUTION, ...self::MAPPED_ATTRIBUTION, ...self::CLICK_IDS],
            ),
        ];
    }

    /**
     * The custom field key of a `cf.<key>` target; null for another target.
     */
    public static function customFieldKey(string $target): ?string
    {
        return str_starts_with($target, self::CUSTOM_FIELD_PREFIX) ? Str::after($target, self::CUSTOM_FIELD_PREFIX) : null;
    }
}
