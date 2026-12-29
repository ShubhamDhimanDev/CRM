<?php

namespace App\Modules\Catalogue\Enums;

/**
 * Why the quantity on hand changed (DES-0027).
 */
enum StockMovementKind: string
{
    /** Somebody counted: the quantity is the new quantity on hand. */
    case Count = 'count';
    case Received = 'received';
    case Removed = 'removed';
    /** An invoice was issued. */
    case Sold = 'sold';
    /** That invoice was voided. */
    case Returned = 'returned';

    /**
     * The ones a person can enter.
     *
     * @return list<self>
     */
    public static function byHand(): array
    {
        return [self::Count, self::Received, self::Removed];
    }

    public function label(): string
    {
        return match ($this) {
            self::Count => 'Counted',
            self::Received => 'Received',
            self::Removed => 'Taken out',
            self::Sold => 'Sold',
            self::Returned => 'Sale undone',
        };
    }
}
