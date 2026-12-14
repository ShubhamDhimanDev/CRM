<?php

namespace App\Modules\Platform\Enums;

/**
 * How dates are written across the install (`platform.regional.date_format`).
 *
 * Values are display patterns the frontend understands; `phpFormat()` gives
 * the matching PHP `date()` format for PDFs and mail.
 */
enum DateFormat: string
{
    case YearMonthDay = 'YYYY-MM-DD';

    case DayMonthYear = 'DD/MM/YYYY';

    case MonthDayYear = 'MM/DD/YYYY';

    case DayMonthYearDotted = 'DD.MM.YYYY';

    case DayMonthYearDashed = 'DD-MM-YYYY';

    public function phpFormat(): string
    {
        return match ($this) {
            self::YearMonthDay => 'Y-m-d',
            self::DayMonthYear => 'd/m/Y',
            self::MonthDayYear => 'm/d/Y',
            self::DayMonthYearDotted => 'd.m.Y',
            self::DayMonthYearDashed => 'd-m-Y',
        };
    }
}
