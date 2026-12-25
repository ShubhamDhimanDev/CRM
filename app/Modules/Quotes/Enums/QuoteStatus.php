<?php

namespace App\Modules\Quotes\Enums;

/**
 * Where a quote stands (DES-0009 "Quote lifecycle"). "Expired" is not a
 * status: it is a sent quote after its last valid day.
 */
enum QuoteStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Superseded = 'superseded';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Sent => 'Sent',
            self::Accepted => 'Accepted',
            self::Superseded => 'Replaced',
            self::Cancelled => 'Cancelled',
        };
    }
}
