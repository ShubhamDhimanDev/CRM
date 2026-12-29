<?php

namespace App\Modules\Catalogue\Enums;

/**
 * How much of an item there is, for the list and its filter: worked out from
 * `stock_quantity` and `stock_low_at` (DES-0027).
 */
enum StockLevel: string
{
    case InStock = 'in_stock';
    case Low = 'low';
    case Out = 'out';
    case NotCounted = 'not_counted';

    public function label(): string
    {
        return match ($this) {
            self::InStock => 'In stock',
            self::Low => 'Low',
            self::Out => 'Out of stock',
            self::NotCounted => 'Not counted',
        };
    }
}
