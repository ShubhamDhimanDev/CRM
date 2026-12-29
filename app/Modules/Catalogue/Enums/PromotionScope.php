<?php

namespace App\Modules\Catalogue\Enums;

/**
 * Which catalogue items a promotion is for (DES-0027).
 */
enum PromotionScope: string
{
    case All = 'all';
    case Products = 'products';
    case Services = 'services';
    /** The ones chosen by hand. */
    case Items = 'items';

    public function label(): string
    {
        return match ($this) {
            self::All => 'All products and services',
            self::Products => 'All products',
            self::Services => 'All services',
            self::Items => 'Chosen items',
        };
    }
}
