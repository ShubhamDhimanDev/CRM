<?php

namespace App\Modules\Leads\Data;

use Illuminate\Support\Str;

/**
 * How a lead arrived, as the source reports it (DES-0007 "Leads", #5, #6,
 * #9): UTM values, page addresses, click ids, ad details and the place the
 * service is for. It comes from outside, so blank values are dropped and
 * long ones cut instead of refusing the lead.
 */
final readonly class AttributionData
{
    public const int TEXT_MAX = 255;

    public const int ID_MAX = 100;

    public const int URL_MAX = 2000;

    public const int POSTCODE_MAX = 20;

    public const int CLICK_IDS_MAX = 20;

    /**
     * @param  array<array-key, mixed>  $clickIds  Keyed by parameter name, such as `gclid`
     */
    public function __construct(
        public ?string $utmSource = null,
        public ?string $utmMedium = null,
        public ?string $utmCampaign = null,
        public ?string $utmTerm = null,
        public ?string $utmContent = null,
        public ?string $referrer = null,
        public ?string $landingPage = null,
        public array $clickIds = [],
        public ?string $campaignId = null,
        public ?string $adsetId = null,
        public ?string $adId = null,
        public ?string $formExternalId = null,
        public ?string $campaignName = null,
        public ?string $adsetName = null,
        public ?string $adName = null,
        public ?string $formName = null,
        public ?string $postcode = null,
        public ?string $locality = null,
    ) {}

    /**
     * The attribution's columns, without the place, the channel and the area.
     *
     * @return array<string, string|array<string, string>|null>
     */
    public function attributes(): array
    {
        return [
            'utm_source' => self::tidy($this->utmSource, self::TEXT_MAX),
            'utm_medium' => self::tidy($this->utmMedium, self::TEXT_MAX),
            'utm_campaign' => self::tidy($this->utmCampaign, self::TEXT_MAX),
            'utm_term' => self::tidy($this->utmTerm, self::TEXT_MAX),
            'utm_content' => self::tidy($this->utmContent, self::TEXT_MAX),
            'referrer' => self::tidy($this->referrer, self::URL_MAX),
            'landing_page' => self::tidy($this->landingPage, self::URL_MAX),
            'click_ids' => $this->tidyClickIds() ?: null,
            'campaign_id' => self::tidy($this->campaignId, self::ID_MAX),
            'adset_id' => self::tidy($this->adsetId, self::ID_MAX),
            'ad_id' => self::tidy($this->adId, self::ID_MAX),
            'form_external_id' => self::tidy($this->formExternalId, self::ID_MAX),
            'campaign_name' => self::tidy($this->campaignName, self::TEXT_MAX),
            'adset_name' => self::tidy($this->adsetName, self::TEXT_MAX),
            'ad_name' => self::tidy($this->adName, self::TEXT_MAX),
            'form_name' => self::tidy($this->formName, self::TEXT_MAX),
        ];
    }

    /**
     * The click ids that have a value, by lower-case name.
     *
     * @return array<string, string>
     */
    public function tidyClickIds(): array
    {
        $ids = [];

        foreach ($this->clickIds as $name => $value) {
            $name = strtolower(trim((string) $name));
            $value = is_string($value) ? self::tidy($value, self::TEXT_MAX) : null;

            if ($value !== null && preg_match('/^[a-z][a-z0-9_]{0,29}$/D', $name) === 1 && count($ids) < self::CLICK_IDS_MAX) {
                $ids[$name] = $value;
            }
        }

        return $ids;
    }

    public function hasUtm(): bool
    {
        return array_any(
            [$this->utmSource, $this->utmMedium, $this->utmCampaign, $this->utmTerm, $this->utmContent],
            fn (?string $value): bool => self::tidy($value, self::TEXT_MAX) !== null,
        );
    }

    /**
     * The host of the site that sent the visitor; null without one, or when
     * the visitor came from another page of the same site.
     */
    public function referrerHost(): ?string
    {
        $referrer = self::host($this->referrer);
        $landing = self::host($this->landingPage);

        if ($referrer === null || $landing === null) {
            return $referrer;
        }

        $isOwnSite = $referrer === $landing || str_ends_with($referrer, '.'.$landing) || str_ends_with($landing, '.'.$referrer);

        return $isOwnSite ? null : $referrer;
    }

    /**
     * Whether anything tells how the visitor found the business.
     */
    public function hasSignals(): bool
    {
        return $this->tidyClickIds() !== []
            || $this->hasUtm()
            || $this->referrerHost() !== null
            || self::tidy($this->campaignId, self::ID_MAX) !== null
            || self::tidy($this->campaignName, self::TEXT_MAX) !== null;
    }

    /**
     * Trimmed and cut to the column's length; null when blank.
     */
    public static function tidy(?string $value, int $maxLength): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : Str::limit($value, $maxLength, '');
    }

    /**
     * The lower-case host of an address without `www.`; the scheme may be
     * missing.
     */
    private static function host(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        $host = parse_url(str_contains($url, '//') ? $url : '//'.$url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        return preg_replace('/^www\./', '', strtolower($host));
    }
}
