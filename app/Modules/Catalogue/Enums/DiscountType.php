<?php

namespace App\Modules\Catalogue\Enums;

/**
 * How a discount on a line or a whole document is given (DES-0009
 * "Calculation").
 */
enum DiscountType: string
{
    case Percent = 'percent';
    case Amount = 'amount';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'Percentage',
            self::Amount => 'Amount',
        };
    }
}
