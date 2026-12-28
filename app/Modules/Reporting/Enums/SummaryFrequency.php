<?php

namespace App\Modules\Reporting\Enums;

/**
 * How often the report email is sent (#63).
 */
enum SummaryFrequency: string
{
    /**
     * On the chosen weekday, about the seven days before it.
     */
    case Weekly = 'weekly';

    /**
     * On the first day of the month, about the month before it.
     */
    case Monthly = 'monthly';
}
