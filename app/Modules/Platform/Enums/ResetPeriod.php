<?php

namespace App\Modules\Platform\Enums;

use Carbon\CarbonImmutable;

/**
 * When a number sequence starts at 1 again (DES-0009 "Numbering").
 */
enum ResetPeriod: string
{
    case Never = 'never';
    case Yearly = 'yearly';
    case Monthly = 'monthly';

    /**
     * The period a moment falls in, as stored in
     * `number_sequences.current_period`; null when numbers never start again.
     *
     * @param  CarbonImmutable  $date  In the install timezone
     */
    public function periodOf(CarbonImmutable $date): ?string
    {
        return match ($this) {
            self::Never => null,
            self::Yearly => $date->format('Y'),
            self::Monthly => $date->format('Y-m'),
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Never => 'Never',
            self::Yearly => 'Every year',
            self::Monthly => 'Every month',
        };
    }
}
