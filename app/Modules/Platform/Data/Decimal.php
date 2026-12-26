<?php

namespace App\Modules\Platform\Data;

use Stringable;
use ValueError;

/**
 * An exact decimal number of any size, computed by the bcmath extension. It
 * does what the app needs of `BcMath\Number`, which only exists from PHP 8.4
 * (ADR-0010), with the same results.
 *
 * Sums, differences and products are exact. A quotient is cut off at the
 * decimal places asked for; `round()` rounds half away from zero.
 */
final readonly class Decimal implements Stringable
{
    /**
     * @var numeric-string
     */
    public string $value;

    /**
     * Decimal places of the value, counting zeros at the end.
     */
    public int $scale;

    /**
     * @param  numeric-string|int  $value  A plain decimal such as `"1234.50"` or `-3`
     *
     * @throws ValueError when the value is not a plain decimal
     */
    public function __construct(string|int $value)
    {
        $value = (string) $value;
        $point = strpos($value, '.');

        $this->scale = $point === false ? 0 : strlen($value) - $point - 1;
        $this->value = bcadd($value, '0', $this->scale);
    }

    /**
     * @param  self|numeric-string|int  $other
     */
    public function add(self|string|int $other): self
    {
        $other = self::from($other);

        return new self(bcadd($this->value, $other->value, max($this->scale, $other->scale)));
    }

    /**
     * @param  self|numeric-string|int  $other
     */
    public function sub(self|string|int $other): self
    {
        $other = self::from($other);

        return new self(bcsub($this->value, $other->value, max($this->scale, $other->scale)));
    }

    /**
     * @param  self|numeric-string|int  $other
     */
    public function mul(self|string|int $other): self
    {
        $other = self::from($other);

        return new self(bcmul($this->value, $other->value, $this->scale + $other->scale));
    }

    /**
     * @param  self|numeric-string|int  $other
     * @param  int  $scale  Decimal places of the result; the rest is cut off
     */
    public function div(self|string|int $other, int $scale): self
    {
        return new self(bcdiv($this->value, self::from($other)->value, $scale));
    }

    /**
     * The remainder of a division to a whole number, with the sign of this number.
     *
     * @param  self|numeric-string|int  $other
     */
    public function mod(self|string|int $other): self
    {
        $other = self::from($other);

        return new self(bcmod($this->value, $other->value, max($this->scale, $other->scale)));
    }

    /**
     * @param  int  $exponent  Zero or more
     */
    public function pow(int $exponent): self
    {
        return new self(bcpow($this->value, (string) $exponent, $this->scale * $exponent));
    }

    /**
     * Rounded half away from zero, with exactly the decimal places asked for.
     */
    public function round(int $scale): self
    {
        $half = bcdiv('5', bcpow('10', (string) ($scale + 1)), $scale + 1);

        return new self($this->compare(0) < 0 ? bcsub($this->value, $half, $scale) : bcadd($this->value, $half, $scale));
    }

    /**
     * Below zero, zero or above zero when this number is smaller than, equal
     * to or larger than the other.
     *
     * @param  self|numeric-string|int  $other
     */
    public function compare(self|string|int $other): int
    {
        $other = self::from($other);

        return bccomp($this->value, $other->value, max($this->scale, $other->scale));
    }

    public function __toString(): string
    {
        return $this->value;
    }

    /**
     * @param  self|numeric-string|int  $number
     */
    private static function from(self|string|int $number): self
    {
        return $number instanceof self ? $number : new self($number);
    }
}
