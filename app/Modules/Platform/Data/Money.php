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
        return $this->amount->compare($other->amount) === 0;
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
     */
    public function toDecimalString(int $decimals): string
    {
        return $this->amount->round($decimals, RoundingMode::HalfAwayFromZero)->value;
    }

    /**
     * The `decimal(19, 4)` column form, for example `"1234.5000"`.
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
