<?php

namespace App\Modules\Platform\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\GuardsSettingsChanges;
use App\Modules\Platform\Contracts\MoneyValueRegistry;
use App\Modules\Platform\Contracts\SettingsGroup;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Enums\DateFormat;
use App\Modules\Platform\Enums\TimeFormat;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use ResourceBundle;

/**
 * Group `platform.regional`: locale, timezone, currency and formats
 * (DES-0002 "Phase 1 settings groups", DES-0009 M1).
 *
 * Numbers and money are formatted from the locale with intl, so there is no
 * separate number format. The currency has no default: `crm:install` sets it
 * from the pack, and once set it cannot change while money values are stored
 * (DES-0009 M1, DES-0002 P9).
 */
final class RegionalSettings implements GuardsSettingsChanges, SettingsGroup
{
    use ReadsSettingsValues;

    public const int LOCALE_MAX = 35;

    /**
     * @param  string  $locale  BCP 47, for example `en-AU`
     * @param  string  $timezone  IANA, for example `Australia/Sydney`
     * @param  string|null  $currency  ISO 4217, for example `AUD`; null until installed
     * @param  int  $week_starts_on  0 (Sunday) to 6 (Saturday)
     * @param  list<int>  $business_days  ISO weekdays, 1 (Monday) to 7 (Sunday)
     */
    public function __construct(
        public readonly string $locale,
        public readonly string $timezone,
        public readonly ?string $currency,
        public readonly DateFormat $date_format,
        public readonly TimeFormat $time_format,
        public readonly int $week_starts_on,
        public readonly array $business_days,
    ) {}

    public static function group(): string
    {
        return 'platform.regional';
    }

    public static function defaults(): array
    {
        return [
            'locale' => 'en',
            'timezone' => 'UTC',
            'currency' => null,
            'date_format' => DateFormat::YearMonthDay->value,
            'time_format' => TimeFormat::TwentyFourHour->value,
            'week_starts_on' => 1,
            'business_days' => [1, 2, 3, 4, 5],
        ];
    }

    public static function rules(): array
    {
        return [
            'locale' => ['required', 'string', 'max:'.self::LOCALE_MAX, Rule::in(self::supportedLocales())],
            'timezone' => ['required', 'string', 'timezone:all'],
            'currency' => ['nullable', 'string', 'size:3', Rule::in(Currency::codes())],
            'date_format' => ['required', Rule::enum(DateFormat::class)],
            'time_format' => ['required', Rule::enum(TimeFormat::class)],
            'week_starts_on' => ['required', 'integer', 'between:0,6'],
            'business_days' => ['required', 'array', 'list', 'min:1', 'max:7'],
            'business_days.*' => ['integer', 'distinct', 'between:1,7'],
        ];
    }

    /**
     * Refuses removing a currency that is set (REV-0005 finding 3), and
     * changing it once any module has stored a money value; the registry is
     * asked only when it changes.
     *
     * @throws ValidationException
     */
    public static function guardChanges(array $before, array $after): void
    {
        $currentCurrency = self::nullableString($before['currency'] ?? null);
        $newCurrency = self::nullableString($after['currency'] ?? null);

        if ($currentCurrency === null || $currentCurrency === $newCurrency) {
            return;
        }

        if ($newCurrency === null) {
            throw ValidationException::withMessages(['currency' => __('The currency cannot be removed once it is set.')]);
        }

        if (app(MoneyValueRegistry::class)->anyStored()) {
            throw ValidationException::withMessages(['currency' => __(MoneyValueRegistry::LOCKED_MESSAGE)]);
        }
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $businessDays = array_values(array_unique(array_filter(
            self::intList($values['business_days']),
            fn (int $day): bool => $day >= 1 && $day <= 7,
        )));
        sort($businessDays);

        $weekStartsOn = self::intValue($values['week_starts_on'], 1);

        return new self(
            locale: self::stringValue($values['locale'], 'en'),
            timezone: self::stringValue($values['timezone'], 'UTC'),
            currency: self::nullableString($values['currency']),
            date_format: DateFormat::tryFrom(self::stringValue($values['date_format'], '')) ?? DateFormat::YearMonthDay,
            time_format: TimeFormat::tryFrom(self::stringValue($values['time_format'], '')) ?? TimeFormat::TwentyFourHour,
            week_starts_on: $weekStartsOn >= 0 && $weekStartsOn <= 6 ? $weekStartsOn : 1,
            business_days: $businessDays,
        );
    }

    public function toArray(): array
    {
        return [
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'date_format' => $this->date_format->value,
            'time_format' => $this->time_format->value,
            'week_starts_on' => $this->week_starts_on,
            'business_days' => $this->business_days,
        ];
    }

    /**
     * The locales intl (ICU) can format, as BCP 47 tags such as `en-AU`.
     *
     * @return list<string>
     */
    public static function supportedLocales(): array
    {
        $locales = ResourceBundle::getLocales('');

        return array_values(array_map(
            fn (string $locale): string => str_replace('_', '-', $locale),
            is_array($locales) ? $locales : [],
        ));
    }
}
