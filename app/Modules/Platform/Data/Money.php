<?php

namespace App\Modules\Platform\Data;

use BcMath\Number;
use InvalidArgumentException;
use JsonSerializable;
use RoundingMode;
use Stringable;
use ValueError;

/**
 * An amount of the install currency (DES-0009 M4): a `BcMath\Number` with
 * up to four decimal places, never a float.
 *
 * Arithmetic stays exact; rounding is explicit and always half away from
 * zero (M5). `rounded()` rounds an amount to the currency's minor units
 * (M3); `storageValue()` is the `decimal(19, 4)` column form. The string
 * and JSON forms are the storage form; amounts sent to the browser are
 * rounded to minor units first (M7).
 */
final readonly class Money implements JsonSerializable, Stringable
{
    /**
     * Decimal places stored in every money column (`decimal(19, 4)`, M3).
     */
    public const int SCALE = 4;

    /**
     * The largest amount a money column holds.
     */
    private const string MAX = '999999999999999.9999';

    /**
     * Extra digits of a division before it is rounded. Digits after them are
     * cut off, which never moves a result across a rounding boundary.
     */
    private const int DIVISION_SCALE = 20;

    private function __construct(public Number $amount) {}

    /**
     * @param  Number|numeric-string|int  $amount  A plain decimal such as `"1234.50"` or `-3`; no plus sign, exponent or thousands separators
     *
     * @throws InvalidArgumentException when the amount is not a plain decimal or has more than four decimal places
     */
    public static function of(Number|string|int $amount): self
    {
        if ($amount instanceof Number) {
            $number = $amount;
        } else {
            $text = trim((string) $amount);

            if (! is_numeric($text) || preg_match('/^-?\d+(\.\d+)?$/', $text) !== 1) {
                throw new InvalidArgumentException("Invalid money amount [{$text}].");
            }

            try {
                $number = new Number($text);
            } catch (ValueError) {
                throw new InvalidArgumentException("Invalid money amount [{$text}].");
            }
        }

        if ($number->scale > self::SCALE && $number->round(self::SCALE, RoundingMode::HalfAwayFromZero)->compare($number) !== 0) {
            throw new InvalidArgumentException("Money amounts have at most four decimal places, [{$number->value}] given.");
        }

        return new self($number);
    }

    public static function zero(): self
    {
        return new self(new Number('0'));
    }

    public function plus(self $other): self
    {
        return new self($this->amount->add($other->amount));
    }

    public function minus(self $other): self
    {
        return new self($this->amount->sub($other->amount));
    }

    /**
     * The exact product, for example a unit price times a quantity; round it
     * before storing it.
     *
     * @param  numeric-string  $factor
     */
    public function times(string $factor): self
    {
        return new self($this->amount->mul($factor));
    }

    /**
     * The exact percentage of the amount; round it before storing it.
     *
     * @param  numeric-string  $percent  For example `"10.0000"`
     */
    public function percent(string $percent): self
    {
        return new self($this->amount->mul($percent)->mul('0.01'));
    }

    /**
     * The amount times `$part / $whole`, rounded once to the currency's minor
     * units, for example the tax inside a tax-inclusive amount.
     */
    public function portion(Number $part, Number $whole, Currency $currency): self
    {
        return (new self($this->amount->mul($part)->div($whole, self::DIVISION_SCALE)))->rounded($currency);
    }

    /**
     * Splits the amount over the weights in whole minor units, so the shares
     * always add up to it (DES-0009 T3). The units left after rounding down
     * go to the largest remainders, the first of equal ones. No share is
     * larger than its weight unless the amount is larger than their sum.
     *
     * @param  list<self>  $weights  None negative
     * @return list<self> One share per weight, in the same order
     *
     * @throws InvalidArgumentException when the amount is negative or has parts of a minor unit, a weight is negative, or all are zero and the amount is not
     */
    public function allocate(array $weights, Currency $currency): array
    {
        if ($this->isNegative() || ! $this->equals($this->rounded($currency))) {
            throw new InvalidArgumentException("Only amounts of whole minor units, at least zero, can be allocated, [{$this->amount->value}] given.");
        }

        $sum = new Number(0);

        foreach ($weights as $weight) {
            if ($weight->isNegative()) {
                throw new InvalidArgumentException("Weights cannot be negative, [{$weight->amount->value}] given.");
            }

            $sum = $sum->add($weight->amount);
        }

        if ($this->isZero()) {
            return array_map(fn (): self => self::zero(), $weights);
        }

        if ($sum->compare(0) === 0) {
            throw new InvalidArgumentException('An amount cannot be allocated over weights that are all zero.');
        }

        $unitsPerWhole = (new Number(10))->pow($currency->minorUnits());
        $units = $this->amount->mul($unitsPerWhole)->round(0);
        $left = $units;
        $shares = [];
        $remainders = [];

        foreach ($weights as $index => $weight) {
            $product = $units->mul($weight->amount);
            $shares[$index] = $product->div($sum, 0);
            $remainders[$index] = $product->sub($shares[$index]->mul($sum));
            $left = $left->sub($shares[$index]);
        }

        uksort($remainders, fn (int $a, int $b): int => $remainders[$b]->compare($remainders[$a]) ?: $a <=> $b);

        $rank = array_flip(array_keys($remainders));
        $allocated = [];

        foreach ($shares as $index => $share) {
            $units = $left->compare($rank[$index]) > 0 ? $share->add(1) : $share;
            $allocated[] = new self($units->div($unitsPerWhole, $currency->minorUnits()));
        }

        return $allocated;
    }

    /**
     * Below zero, zero or above zero when this amount is smaller than, equal
     * to or larger than the other.
     */
    public function compare(self $other): int
    {
        return $this->amount->compare($other->amount);
    }

    /**
     * Whether a money column can hold the amount (`decimal(19, 4)`).
     */
    public function isStorable(): bool
    {
        $stored = $this->amount->round(self::SCALE, RoundingMode::HalfAwayFromZero);

        return $stored->compare(self::MAX) <= 0 && $stored->compare('-'.self::MAX) >= 0;
    }

    public function isZero(): bool
    {
        return $this->amount->compare(0) === 0;
    }

    public function isNegative(): bool
    {
        return $this->amount->compare(0) < 0;
    }

    public function equals(self $other): bool
    {
        return $this->compare($other) === 0;
    }

    /**
     * Rounded half away from zero to the currency's minor units (M3, M5).
     */
    public function rounded(Currency $currency): self
    {
        return new self($this->amount->round($currency->minorUnits(), RoundingMode::HalfAwayFromZero));
    }

    /**
     * The value with exactly `$decimals` places, rounded half away from
     * zero, for example `"1234.50"` with two.
     *
     * @return numeric-string
     */
    public function toDecimalString(int $decimals): string
    {
        return $this->amount->round($decimals, RoundingMode::HalfAwayFromZero)->value;
    }

    /**
     * The `decimal(19, 4)` column form, for example `"1234.5000"`.
     *
     * @return numeric-string
     */
    public function storageValue(): string
    {
        return $this->toDecimalString(self::SCALE);
    }

    public function __toString(): string
    {
        return $this->storageValue();
    }

    public function jsonSerialize(): string
    {
        return $this->storageValue();
    }
}
