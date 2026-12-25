<?php

namespace App\Modules\Contacts\Contracts;

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/**
 * Turns a phone number as entered into E.164 (`+61412345678`) for matching
 * and duplicates (DES-0007 K6), with the approved
 * `giggsey/libphonenumber-for-php`. A number without a country code is read
 * in the default region: the business address country, else the region of
 * the install locale (`en_AU` -> `AU`). A number that cannot be parsed or is
 * not a possible number gives null, and the contact keeps it as entered.
 */
class PhoneNormalizer
{
    public function __construct(private readonly Settings $settings) {}

    public function toE164(?string $phone, ?string $region = null): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $util = PhoneNumberUtil::getInstance();

        try {
            $number = $util->parse($phone, $region ?? $this->defaultRegion());
        } catch (NumberParseException) {
            return null;
        }

        if (! $util->isPossibleNumber($number)) {
            return null;
        }

        $e164 = $util->format($number, PhoneNumberFormat::E164);

        return strlen($e164) <= 16 ? $e164 : null;
    }

    /**
     * How an E.164 number may start when the user has typed the first part
     * of a phone number, with or without the country code; none when the
     * text is not one or has fewer than four digits.
     *
     * @return list<string>
     */
    public function prefixes(string $text): array
    {
        if (preg_match('/^\+?[\d\s().\/-]+$/', trim($text)) !== 1) {
            return [];
        }

        $digits = (string) preg_replace('/\D/', '', $text);

        if (strlen($digits) < 4 || strlen($digits) > 17) {
            return [];
        }

        if (str_starts_with(trim($text), '+')) {
            return ['+'.$digits];
        }

        if (str_starts_with($digits, '00')) {
            return ['+'.substr($digits, 2)];
        }

        $prefixes = ['+'.$digits];
        $region = $this->defaultRegion();
        $util = PhoneNumberUtil::getInstance();
        $countryCode = $region === null ? 0 : $util->getCountryCodeForRegion($region);

        if ($region !== null && $countryCode !== 0) {
            $trunk = (string) $util->getNddPrefixForRegion($region, true);
            $national = $trunk !== '' && str_starts_with($digits, $trunk) ? substr($digits, strlen($trunk)) : $digits;
            $prefixes[] = '+'.$countryCode.$national;
        }

        return array_values(array_unique($prefixes));
    }

    /**
     * The two-letter region numbers without a country code are read in; null
     * when neither setting names one.
     */
    public function defaultRegion(): ?string
    {
        $country = $this->settings->get(BusinessSettings::class)->address['country'] ?? null;

        if (is_string($country) && preg_match('/^[A-Z]{2}$/', $country) === 1) {
            return $country;
        }

        $locale = $this->settings->get(RegionalSettings::class)->locale;

        return preg_match('/^[a-z]{2,3}[_-]([A-Z]{2})\b/', $locale, $match) === 1 ? $match[1] : null;
    }
}
