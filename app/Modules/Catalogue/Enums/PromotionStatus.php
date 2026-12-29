<?php

namespace App\Modules\Catalogue\Enums;

/**
 * Where a promotion stands today: worked out from its days and its switch.
 */
enum PromotionStatus: string
{
    case Running = 'running';
    case Scheduled = 'scheduled';
    case Ended = 'ended';
    case Off = 'off';

    public function label(): string
    {
        return match ($this) {
            self::Running => 'Running',
            self::Scheduled => 'Scheduled',
            self::Ended => 'Ended',
            self::Off => 'Switched off',
        };
    }
}
