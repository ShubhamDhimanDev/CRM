<?php

namespace App\Modules\Leads\Data;

use App\Modules\Leads\Enums\SourceType;

/**
 * The conditions of a channel rule (DES-0007 K10), stored as JSON. Every
 * condition that is set must hold; a list holds when any of its values
 * does. Alternatives are separate rules, tried in order.
 */
final readonly class ChannelConditions
{
    /** The conditions that list values, by their JSON key. */
    public const array LISTS = ['click_ids', 'utm_medium', 'utm_source', 'referrer_domains', 'source_types'];

    /** The yes-or-no conditions. */
    public const array FLAGS = ['has_referrer', 'has_utm'];

    /**
     * @param  list<string>  $clickIds  Click id names, such as `gclid`
     * @param  list<string>  $utmMediums
     * @param  list<string>  $utmSources
     * @param  list<string>  $referrerDomains  `example.com` also covers its subdomains; `google.*` any country's ending
     * @param  list<string>  $sourceTypes  Values of `SourceType`
     */
    private function __construct(
        public array $clickIds,
        public array $utmMediums,
        public array $utmSources,
        public array $referrerDomains,
        public array $sourceTypes,
        public ?bool $hasReferrer,
        public ?bool $hasUtm,
    ) {}

    /**
     * @param  array<array-key, mixed>  $conditions
     */
    public static function fromArray(array $conditions): self
    {
        return new self(
            clickIds: self::values($conditions['click_ids'] ?? null),
            utmMediums: self::values($conditions['utm_medium'] ?? null),
            utmSources: self::values($conditions['utm_source'] ?? null),
            referrerDomains: self::values($conditions['referrer_domains'] ?? null),
            sourceTypes: self::values($conditions['source_types'] ?? null),
            hasReferrer: is_bool($conditions['has_referrer'] ?? null) ? $conditions['has_referrer'] : null,
            hasUtm: is_bool($conditions['has_utm'] ?? null) ? $conditions['has_utm'] : null,
        );
    }

    /**
     * Only the conditions that are set.
     *
     * @return array<string, list<string>|bool>
     */
    public function toArray(): array
    {
        return array_filter([
            'click_ids' => $this->clickIds,
            'utm_medium' => $this->utmMediums,
            'utm_source' => $this->utmSources,
            'referrer_domains' => $this->referrerDomains,
            'source_types' => $this->sourceTypes,
            'has_referrer' => $this->hasReferrer,
            'has_utm' => $this->hasUtm,
        ], fn (array|bool|null $condition): bool => $condition !== null && $condition !== []);
    }

    /**
     * Whether the lead meets every condition. Without any, none is met.
     */
    public function matches(AttributionData $attribution, SourceType $sourceType): bool
    {
        if ($this->toArray() === []) {
            return false;
        }

        $host = $attribution->referrerHost();

        return ($this->clickIds === [] || array_intersect($this->clickIds, array_keys($attribution->tidyClickIds())) !== [])
            && ($this->utmMediums === [] || in_array(self::fold($attribution->utmMedium), $this->utmMediums, true))
            && ($this->utmSources === [] || in_array(self::fold($attribution->utmSource), $this->utmSources, true))
            && ($this->referrerDomains === [] || ($host !== null && $this->coversHost($host)))
            && ($this->sourceTypes === [] || in_array($sourceType->value, $this->sourceTypes, true))
            && ($this->hasReferrer === null || $this->hasReferrer === ($host !== null))
            && ($this->hasUtm === null || $this->hasUtm === $attribution->hasUtm());
    }

    private function coversHost(string $host): bool
    {
        return array_any($this->referrerDomains, function (string $domain) use ($host): bool {
            if (str_ends_with($domain, '.*')) {
                return preg_match('/(?:^|\.)'.preg_quote(substr($domain, 0, -2), '/').'\.[a-z]{2,3}(?:\.[a-z]{2})?$/D', $host) === 1;
            }

            return $host === $domain || str_ends_with($host, '.'.$domain);
        });
    }

    private static function fold(?string $value): string
    {
        return mb_strtolower(trim((string) $value));
    }

    /**
     * @return list<string>
     */
    private static function values(mixed $values): array
    {
        $values = is_array($values) ? array_filter($values, is_string(...)) : [];

        return array_values(array_unique(array_filter(array_map(self::fold(...), $values), fn (string $value): bool => $value !== '')));
    }
}
