<?php

namespace App\Modules\Catalogue\Enums;

/**
 * How a bulk price change works out the new price (DES-0009 "Catalogue", #38).
 */
enum PriceOperation: string
{
    case Percent = 'percent';
    case Amount = 'amount';
    case Set = 'set';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'By a percentage',
            self::Amount => 'By an amount',
            self::Set => 'To a fixed price',
        };
    }
}
