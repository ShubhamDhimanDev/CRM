<?php

namespace App\Modules\Catalogue\Enums;

/**
 * Which price a bulk price change is about (DES-0009 "Catalogue", #38).
 */
enum PriceTarget: string
{
    case Sell = 'sell';
    case Cost = 'cost';

    /**
     * The column of `catalogue_items`.
     */
    public function column(): string
    {
        return match ($this) {
            self::Sell => 'sell_price',
            self::Cost => 'cost_price',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Sell => 'Sell price',
            self::Cost => 'Cost price',
        };
    }
}
