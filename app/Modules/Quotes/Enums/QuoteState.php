<?php

namespace App\Modules\Quotes\Enums;

/**
 * Where a quote stands as people see it: its status, with a sent quote
 * after its last valid day as "expired". Worked out by
 * `Queries\QuoteStates`, never stored.
 */
enum QuoteState: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Expired = 'expired';
    case Accepted = 'accepted';
    case Superseded = 'superseded';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Expired => 'Expired',
            default => $this->status()->label(),
        };
    }

    /**
     * The status that is stored for it.
     */
    public function status(): QuoteStatus
    {
        return match ($this) {
            self::Draft => QuoteStatus::Draft,
            self::Sent, self::Expired => QuoteStatus::Sent,
            self::Accepted => QuoteStatus::Accepted,
            self::Superseded => QuoteStatus::Superseded,
            self::Cancelled => QuoteStatus::Cancelled,
        };
    }
}
