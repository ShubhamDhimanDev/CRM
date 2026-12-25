<?php

namespace App\Modules\Catalogue\Enums;

/**
 * Whether an item is offered, as the list shows and filters it: worked out
 * from `is_active` and `archived_at`.
 */
enum ItemAvailability: string
{
    case Active = 'active';
    case Off = 'off';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Off => 'Switched off',
            self::Archived => 'Archived',
        };
    }
}
