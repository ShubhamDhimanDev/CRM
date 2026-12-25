<?php

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Data\Money;

/**
 * Writes amounts the way people read them (DES-0009 M8): in the install's
 * locale and currency, for PDFs, messages, merge fields and timeline entries.
 * CSV files use `Money::toDecimalString()` instead.
 */
interface MoneyFormatter
{
    /**
     * For example `$1,234.50`.
     */
    public function format(Money $money): string;
}
