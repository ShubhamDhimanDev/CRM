<?php

namespace App\Modules\Activities\Enums;

/**
 * A task's state (DES-0007 "Activities", #28). Open tasks past their due
 * time are overdue.
 */
enum TaskStatus: string
{
    case Open = 'open';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }
}
