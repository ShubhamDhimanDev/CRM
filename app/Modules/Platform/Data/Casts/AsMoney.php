<?php

namespace App\Modules\Platform\Data\Casts;

use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Decimal;
use App\Modules\Platform\Data\Money;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\ComparesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Casts a `decimal(19, 4)` money column to `Data\Money` (DES-0009 M4 and its
 * schema notes).
 *
 * Writes the four-place string form, rounded by PHP so neither database
 * rounds or keeps extra places. Amount columns use `AsMoney::rounded()`,
 * which first rounds to the install currency's minor units (M3); unit and
 * cost prices use the plain cast and keep four places.
 *
 * SQLite returns decimal columns as `int` or `float`; those are read through
 * `sprintf('%.4F')`, never `(string) $float`, which can give exponent notation.
 *
 * @implements CastsAttributes<Money, Money|Decimal|numeric-string|int>
 */
final readonly class AsMoney implements CastsAttributes, ComparesCastableAttributes
{
    private const string MINOR_UNITS = 'minor';

    private bool $roundToMinorUnits;

    public function __construct(string ...$options)
    {
        $this->roundToMinorUnits = in_array(self::MINOR_UNITS, $options, true);
    }

    /**
     * The cast for amounts: rounded to the install currency's minor units on
     * write, for example `'value' => AsMoney::rounded()`.
     */
    public static function rounded(): string
    {
        return self::class.':'.self::MINOR_UNITS;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        return match (true) {
            $value === null => null,
            is_int($value) => Money::of($value),
            is_float($value) => Money::of(sprintf('%.4F', $value)),
            is_string($value) && is_numeric($value) => Money::of($value),
            default => throw new InvalidArgumentException("The money column [{$key}] holds a value that is not a number."),
        };
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! $value instanceof Money) {
            $value = Money::of($value);
        }

        if ($this->roundToMinorUnits) {
            $value = $value->rounded(Currency::install());
        }

        return $value->storageValue();
    }

    /**
     * Whether two stored values are the same amount: SQLite's `40` and the
     * `40.0000` being written are, so an unchanged price is not a change.
     */
    public function compare(Model $model, string $key, mixed $firstValue, mixed $secondValue): bool
    {
        $first = $this->get($model, $key, $firstValue, []);
        $second = $this->get($model, $key, $secondValue, []);

        return $first === null || $second === null ? $first === $second : $first->equals($second);
    }
}
