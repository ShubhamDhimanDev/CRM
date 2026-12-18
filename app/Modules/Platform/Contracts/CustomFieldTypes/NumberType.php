<?php

namespace App\Modules\Platform\Contracts\CustomFieldTypes;

use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Support\Fluent;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;

/**
 * A number with `config.decimals` (0-6) decimal places between `config.min`
 * and `config.max`, stored in `value_number` (decimal(20, 6): 14 integer
 * digits). Values are numeric strings, never floats (DES-0005 "Numbers"),
 * so nothing is lost to rounding.
 */
class NumberType extends BaseType
{
    public const int MAX_DECIMALS = 6;

    /**
     * The largest magnitude decimal(20, 6) holds.
     */
    public const string LIMIT = '99999999999999.999999';

    public function key(): string
    {
        return 'number';
    }

    public function label(): string
    {
        return __('Number');
    }

    public function storage(): CustomFieldStorage
    {
        return CustomFieldStorage::Number;
    }

    public function configRules(): array
    {
        return [
            'config.min' => ['nullable', 'numeric', 'min:-'.self::LIMIT, 'max:'.self::LIMIT],
            'config.max' => [
                'nullable',
                'numeric',
                'min:-'.self::LIMIT,
                'max:'.self::LIMIT,
                Rule::when(fn (Fluent $input): bool => is_numeric($input->get('config.min')), ['gte:config.min']),
            ],
            'config.decimals' => ['nullable', 'integer', 'between:0,'.self::MAX_DECIMALS],
        ];
    }

    public function valueRules(CustomField $field, mixed $currentValue = null): array
    {
        $min = $field->configValue('min');
        $max = $field->configValue('max');

        return [
            'numeric',
            'decimal:0,'.$this->decimalsOf($field),
            'min:'.(is_numeric($min) ? $min : '-'.self::LIMIT),
            'max:'.(is_numeric($max) ? $max : self::LIMIT),
        ];
    }

    public function toStorage(mixed $value, CustomField $field): ?string
    {
        return is_int($value) || is_float($value) || (is_string($value) && is_numeric(trim($value)))
            ? self::canonical((string) $value)
            : null;
    }

    public function fromStorage(mixed $stored, CustomField $field): ?string
    {
        if (! is_int($stored) && ! is_float($stored) && ! is_string($stored)) {
            return null;
        }

        $canonical = self::canonical((string) $stored);
        $decimals = $field->configValue('decimals');

        if (! is_int($decimals)) {
            return $canonical;
        }

        return self::roundHalfUp($canonical, $decimals);
    }

    public function format(mixed $value, CustomField $field, RegionalSettings $regional): string
    {
        if (! is_numeric($value)) {
            return '';
        }

        $decimals = $field->configValue('decimals');

        $formatted = is_int($decimals)
            ? Number::format((float) self::roundHalfUp(self::canonical((string) $value), $decimals), precision: $decimals, locale: $regional->locale)
            : Number::format((float) $value, maxPrecision: self::MAX_DECIMALS, locale: $regional->locale);

        return is_string($formatted) ? $formatted : (string) $value;
    }

    public function operators(): array
    {
        return [
            FilterOperator::Equals,
            FilterOperator::NotEquals,
            FilterOperator::LessThan,
            FilterOperator::LessThanOrEqual,
            FilterOperator::GreaterThan,
            FilterOperator::GreaterThanOrEqual,
            FilterOperator::Between,
            FilterOperator::Empty,
            FilterOperator::NotEmpty,
        ];
    }

    public function input(): string
    {
        return 'number';
    }

    public function display(): string
    {
        return 'number';
    }

    /**
     * A plain decimal string without a plus sign, leading zeros or trailing
     * fraction zeros, for example `+007.50` becomes `7.5`. Exponent notation
     * (from floats) is expanded to at most six decimals.
     */
    public static function canonical(string $number): string
    {
        $number = trim($number);

        if (str_contains(strtolower($number), 'e')) {
            $number = rtrim(rtrim(sprintf('%.'.self::MAX_DECIMALS.'F', (float) $number), '0'), '.');
        }

        $negative = str_starts_with($number, '-');
        [$integer, $fraction] = array_pad(explode('.', ltrim($number, '+-'), 2), 2, '');

        $integer = ltrim($integer, '0');
        $integer = $integer === '' ? '0' : $integer;
        $fraction = rtrim($fraction, '0');

        $canonical = $fraction === '' ? $integer : $integer.'.'.$fraction;

        return $negative && $canonical !== '0' ? '-'.$canonical : $canonical;
    }

    /**
     * A canonical decimal string rounded half away from zero to exactly
     * `$decimals` places, on the digits (no float), for example `7.99` to 0
     * places is `8` and `-2.345` to 2 places is `-2.35`. Used when a field's
     * decimals are lowered after values were stored, so reads, exports and
     * documents agree.
     */
    public static function roundHalfUp(string $canonical, int $decimals): string
    {
        $negative = str_starts_with($canonical, '-');
        [$integer, $fraction] = array_pad(explode('.', ltrim($canonical, '-'), 2), 2, '');
        $fraction = str_pad($fraction, $decimals + 1, '0');

        $digits = $integer.substr($fraction, 0, $decimals);

        if ($fraction[$decimals] >= '5') {
            $digits = self::incrementDigits($digits);
        }

        $digits = str_pad($digits, $decimals + 1, '0', STR_PAD_LEFT);
        $integerPart = ltrim(substr($digits, 0, strlen($digits) - $decimals), '0');
        $integerPart = $integerPart === '' ? '0' : $integerPart;
        $rounded = $decimals === 0 ? $integerPart : $integerPart.'.'.substr($digits, -$decimals);

        return $negative && trim($rounded, '0.') !== '' ? '-'.$rounded : $rounded;
    }

    /**
     * Adds one to a string of decimal digits, for example `799` becomes `800`.
     */
    private static function incrementDigits(string $digits): string
    {
        for ($position = strlen($digits) - 1; $position >= 0; $position--) {
            if ($digits[$position] !== '9') {
                return substr($digits, 0, $position).((int) $digits[$position] + 1).str_repeat('0', strlen($digits) - $position - 1);
            }
        }

        return '1'.str_repeat('0', strlen($digits));
    }

    private function decimalsOf(CustomField $field): int
    {
        $decimals = $field->configValue('decimals');

        return is_int($decimals) ? $decimals : self::MAX_DECIMALS;
    }
}
