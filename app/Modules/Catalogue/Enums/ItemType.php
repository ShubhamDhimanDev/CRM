<?php

namespace App\Modules\Catalogue\Enums;

/**
 * What a catalogue item is (DES-0009 "Catalogue").
 */
enum ItemType: string
{
    case Product = 'product';
    case Service = 'service';

    public function label(): string
    {
        return match ($this) {
            self::Product => 'Product',
            self::Service => 'Service',
        };
    }
}
