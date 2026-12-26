<?php

namespace App\Modules\Platform\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\GuardsSettingsChanges;
use App\Modules\Platform\Contracts\MoneyValueRegistry;
use App\Modules\Platform\Contracts\SettingsGroup;
use App\Modules\Platform\Data\Decimal;
use App\Modules\Platform\Enums\TaxRounding;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Group `platform.tax`: the tax basis, rounding and the tax rates
 * (DES-0002 amendment 2026-12-14, P1-P4).
 *
 * Rates are a keyed list, not table rows. A rate's key is permanent and its
 * percent never changes: a rate is archived, never removed, and a new
 * percent is a new key, so catalogue items and document lines can keep the
 * key. Percentages are strings with four decimals (`"10.0000"`), never
 * floats (DES-0009 M4).
 *
 * @phpstan-type Rate array{key: string, name: string, percent: string, archived: bool}
 */
final class TaxSettings implements GuardsSettingsChanges, SettingsGroup
{
    use ReadsSettingsValues;

    public const int TAX_LABEL_MAX = 30;

    public const int RATES_MAX = 30;

    public const int RATE_KEY_MAX = 64;

    public const int RATE_NAME_MAX = 100;

    public const string RATE_KEY_PATTERN = '/^[a-z][a-z0-9_]*$/';

    public const string PERCENT_PATTERN = '/^\d{1,3}(\.\d{1,4})?$/';

    /**
     * @param  list<Rate>  $rates  In display order, archived rates included
     */
    public function __construct(
        public readonly bool $prices_include_tax,
        public readonly TaxRounding $rounding,
        public readonly string $tax_label,
        public readonly array $rates,
        public readonly string $default_rate_key,
    ) {}

    public static function group(): string
    {
        return 'platform.tax';
    }

    public static function defaults(): array
    {
        return [
            'prices_include_tax' => false,
            'rounding' => TaxRounding::PerLine->value,
            'tax_label' => 'Tax',
            'rates' => [
                ['key' => 'exempt', 'name' => 'No tax', 'percent' => '0.0000', 'archived' => false],
            ],
            'default_rate_key' => 'exempt',
        ];
    }

    public static function rules(): array
    {
        return [
            'prices_include_tax' => ['required', 'boolean'],
            'rounding' => ['required', Rule::enum(TaxRounding::class)],
            'tax_label' => ['required', 'string', 'min:1', 'max:'.self::TAX_LABEL_MAX],
            'rates' => ['required', 'array', 'list', 'min:1', 'max:'.self::RATES_MAX],
            'rates.*' => ['array:key,name,percent,archived'],
            'rates.*.key' => ['required', 'string', 'max:'.self::RATE_KEY_MAX, 'regex:'.self::RATE_KEY_PATTERN, 'distinct'],
            'rates.*.name' => ['required', 'string', 'max:'.self::RATE_NAME_MAX],
            'rates.*.percent' => ['required', 'string', 'regex:'.self::PERCENT_PATTERN, self::atMostOneHundred()],
            'rates.*.archived' => ['required', 'boolean'],
            'default_rate_key' => ['required', 'string', 'max:'.self::RATE_KEY_MAX],
        ];
    }

    /**
     * Refuses removing a rate, changing a rate's percent, a default rate that
     * is missing or archived, and switching the tax basis once money values
     * are stored (they would silently be re-read in the other basis).
     *
     * @throws ValidationException
     */
    public static function guardChanges(array $before, array $after): void
    {
        $beforeRates = self::fromArray($before)->rates;
        $saved = self::fromArray($after);
        $afterIndexes = array_flip(array_column($saved->rates, 'key'));
        $errors = [];

        foreach ($beforeRates as $rate) {
            if (! array_key_exists($rate['key'], $afterIndexes)) {
                $errors['rates'] = __('Archive the tax rate ":name" instead of removing it.', ['name' => $rate['name']]);

                continue;
            }

            $index = $afterIndexes[$rate['key']];

            if ($saved->rates[$index]['percent'] !== $rate['percent']) {
                $errors["rates.{$index}.percent"] = __('A tax rate\'s percentage cannot change: archive this rate and add a new one.');
            }
        }

        $default = $saved->rate($saved->default_rate_key);

        if ($default === null || $default['archived']) {
            $errors['default_rate_key'] = __('The default tax rate must be a rate that is not archived.');
        }

        if (self::boolValue($before['prices_include_tax'] ?? null, false) !== $saved->prices_include_tax
            && app(MoneyValueRegistry::class)->anyStored()) {
            $errors['prices_include_tax'] = __(MoneyValueRegistry::LOCKED_MESSAGE);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $rates = [];

        foreach (self::arrayValue($values['rates']) as $rate) {
            if (! is_array($rate) || ! is_string($rate['key'] ?? null) || $rate['key'] === '') {
                continue;
            }

            $rates[] = [
                'key' => $rate['key'],
                'name' => self::stringValue($rate['name'] ?? null, $rate['key']),
                'percent' => self::normalisePercent($rate['percent'] ?? null),
                'archived' => self::boolValue($rate['archived'] ?? null, false),
            ];
        }

        return new self(
            prices_include_tax: self::boolValue($values['prices_include_tax'], false),
            rounding: TaxRounding::tryFrom(self::stringValue($values['rounding'], '')) ?? TaxRounding::PerLine,
            tax_label: self::stringValue($values['tax_label'], 'Tax'),
            rates: $rates,
            default_rate_key: self::stringValue($values['default_rate_key'], 'exempt'),
        );
    }

    public function toArray(): array
    {
        return [
            'prices_include_tax' => $this->prices_include_tax,
            'rounding' => $this->rounding->value,
            'tax_label' => $this->tax_label,
            'rates' => $this->rates,
            'default_rate_key' => $this->default_rate_key,
        ];
    }

    /**
     * The rates offered for new catalogue items and document lines.
     *
     * @return list<Rate>
     */
    public function activeRates(): array
    {
        return array_values(array_filter($this->rates, fn (array $rate): bool => ! $rate['archived']));
    }

    /**
     * Any rate by key, archived or not, so existing references keep working.
     *
     * @return Rate|null
     */
    public function rate(string $key): ?array
    {
        foreach ($this->rates as $rate) {
            if ($rate['key'] === $key) {
                return $rate;
            }
        }

        return null;
    }

    /**
     * The rate for new lines and for catalogue items without their own rate.
     *
     * @return Rate
     *
     * @throws LogicException when the stored default names no active rate (the guard prevents this)
     */
    public function defaultRate(): array
    {
        $rate = $this->rate($this->default_rate_key);

        if ($rate === null || $rate['archived']) {
            throw new LogicException("The default tax rate [{$this->default_rate_key}] does not exist or is archived.");
        }

        return $rate;
    }

    /**
     * A percent as a four-decimal string, computed with `Decimal`.
     * Anything that is not a decimal string (a float, a malformed value)
     * reads as `"0.0000"`; validation keeps such values from being saved.
     */
    private static function normalisePercent(mixed $percent): string
    {
        if (! is_string($percent) || ! is_numeric($percent) || preg_match(self::PERCENT_PATTERN, $percent) !== 1) {
            return '0.0000';
        }

        return (string) (new Decimal($percent))->round(4);
    }

    /**
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private static function atMostOneHundred(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && is_numeric($value) && preg_match(self::PERCENT_PATTERN, $value) === 1
                && (new Decimal($value))->compare('100') > 0) {
                $fail(__('The tax percentage may not be greater than 100.'));
            }
        };
    }
}
