<?php

namespace App\Modules\Platform\Enums;

/**
 * The clock used across the install (`platform.regional.time_format`).
 */
enum TimeFormat: string
{
    case TwelveHour = '12h';

    case TwentyFourHour = '24h';

    public function phpFormat(): string
    {
        return match ($this) {
            self::TwelveHour => 'g:i A',
            self::TwentyFourHour => 'H:i',
        };
    }
}
