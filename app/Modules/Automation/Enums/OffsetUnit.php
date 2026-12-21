<?php

namespace App\Modules\Automation\Enums;

/**
 * The unit of a timed step's offset (DES-0008 N6, "Offsets, timezone and business days").
 */
enum OffsetUnit: string
{
    /**
     * Elapsed minutes added to the UTC instant.
     */
    case Minutes = 'minutes';

    /**
     * Elapsed hours added to the UTC instant: "2 hours before" is always 2 real hours.
     */
    case Hours = 'hours';

    /**
     * Calendar days on the local date, keeping the local wall-clock time across DST changes.
     */
    case Days = 'days';

    /**
     * Calendar weeks (7 days) on the local date, keeping the local wall-clock time.
     */
    case Weeks = 'weeks';

    /**
     * Whether the unit counts local calendar days (and so may take `at` and, for days, `business_days`).
     */
    public function isCalendar(): bool
    {
        return $this === self::Days || $this === self::Weeks;
    }

    /**
     * The largest offset value in this unit, for literal values and settings
     * alike: about ten years, and about ten weeks for minutes.
     */
    public function maxValue(): int
    {
        return match ($this) {
            self::Minutes => 100_000,
            self::Hours => 87_600,
            self::Days => 3_650,
            self::Weeks => 520,
        };
    }
}
