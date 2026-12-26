<?php

namespace App\Modules\Integrations\Adapters\Stripe;

use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Decimal;
use App\Modules\Platform\Data\Money;
use InvalidArgumentException;

/**
 * Amounts the way Stripe counts them: whole numbers of its smallest unit,
 * which is not always the one of ISO 4217 (docs.stripe.com/currencies, read
 * on 2026-12-25).
 */
final class StripeAmounts
{
    /**
     * Without decimals at Stripe.
     */
    private const array ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    /**
     * Counted in hundredths, but only whole amounts can be charged.
     */
    private const array WHOLE_IN_HUNDREDTHS = ['ISK', 'UGX'];

    /**
     * The smallest charge per currency. For others Stripe decides, by what
     * the amount is worth in the currency of the client's bank account.
     */
    private const array MINIMUM = [
        'AED' => '2.00', 'ARS' => '0.50', 'AUD' => '0.50', 'BRL' => '0.50', 'CAD' => '0.50', 'CHF' => '0.50',
        'COP' => '0.50', 'CZK' => '15.00', 'DKK' => '2.50', 'EUR' => '0.50', 'GBP' => '0.30', 'HKD' => '4.00',
        'HUF' => '175.00', 'IDR' => '0.50', 'ILS' => '0.50', 'INR' => '0.50', 'JPY' => '50', 'KRW' => '50',
        'MXN' => '10.00', 'MYR' => '2.00', 'NOK' => '3.00', 'NZD' => '0.50', 'PHP' => '0.50', 'PLN' => '2.00',
        'RON' => '2.00', 'RUB' => '0.50', 'SEK' => '3.00', 'SGD' => '0.50', 'THB' => '10.00', 'USD' => '0.50',
        'ZAR' => '0.50',
    ];

    public static function minimum(Currency $currency): Money
    {
        return array_key_exists($currency->code, self::MINIMUM) ? Money::of(self::MINIMUM[$currency->code]) : self::step($currency);
    }

    /**
     * What every amount is a multiple of. In currencies with three decimals
     * the last one has to be zero.
     */
    public static function step(Currency $currency): Money
    {
        $isWhole = in_array($currency->code, [...self::ZERO_DECIMAL, ...self::WHOLE_IN_HUNDREDTHS], true);

        return Money::of($isWhole ? '1' : '0.01');
    }

    /**
     * @throws InvalidArgumentException when the amount is not a multiple of the step
     */
    public static function toStripe(Money $amount, Currency $currency): int
    {
        if ($amount->amount->mod(self::step($currency)->amount)->compare(0) !== 0) {
            throw new InvalidArgumentException("Stripe cannot take [{$amount}] {$currency->code}.");
        }

        return (int) $amount->amount->mul(self::unitsPerWhole($currency))->round(0)->value;
    }

    public static function fromStripe(int $units, Currency $currency): Money
    {
        return Money::of((new Decimal($units))->div(self::unitsPerWhole($currency), Money::SCALE));
    }

    private static function unitsPerWhole(Currency $currency): Decimal
    {
        $digits = match (true) {
            in_array($currency->code, self::ZERO_DECIMAL, true) => 0,
            in_array($currency->code, self::WHOLE_IN_HUNDREDTHS, true) => 2,
            default => $currency->minorUnits(),
        };

        return (new Decimal(10))->pow($digits);
    }
}
