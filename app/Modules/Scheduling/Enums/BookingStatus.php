<?php

namespace App\Modules\Scheduling\Enums;

/**
 * Where a booking stands (DES-0010 "Booking lifecycle"). Completed and
 * cancelled bookings are final.
 */
enum BookingStatus: string
{
    case Scheduled = 'scheduled';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Booked',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }
}
