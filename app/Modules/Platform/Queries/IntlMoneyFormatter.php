<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use NumberFormatter;
use RuntimeException;

/**
 * Formats amounts with intl, always with the currency's ISO 4217 minor units
 * (DES-0009 M2, M8).
 *
 * intl only takes floats. The amount is rounded before it is converted, and
 * a float holds 15 significant digits, so the text is right for every amount
 * below a trillion. Nothing is calculated with the float.
 */
class IntlMoneyFormatter implements MoneyFormatter
{
    public function __construct(private readonly Settings $settings) {}

    public function format(Money $money): string
    {
        $currency = Currency::install();
        $minorUnits = $currency->minorUnits();

        $formatter = new NumberFormatter($this->settings->get(RegionalSettings::class)->locale, NumberFormatter::CURRENCY);
        $formatter->setTextAttribute(NumberFormatter::CURRENCY_CODE, $currency->code);
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $minorUnits);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $minorUnits);

        $text = $formatter->format((float) $money->toDecimalString($minorUnits));

        if ($text === false) {
            throw new RuntimeException("The amount could not be formatted: {$formatter->getErrorMessage()}");
        }

        return $text;
    }
}
