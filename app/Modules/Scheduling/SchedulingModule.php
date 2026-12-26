<?php

namespace App\Modules\Scheduling;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Scheduling (DES-0001, DES-0010): the technicians who can be booked, the
 * business hours and booking windows, and the bookings of deals.
 *
 * Optional.
 */
class SchedulingModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'scheduling';
    }

    public static function label(): string
    {
        return 'Scheduling';
    }

    public static function description(): string
    {
        return 'Jobs booked in the calendar of technicians, with confirmations and reminders for the customer.';
    }

    public static function icon(): string
    {
        return 'calendar-days';
    }

    public static function isCore(): bool
    {
        return false;
    }

    public static function enabledByDefault(): bool
    {
        return true;
    }

    public static function dependencies(): array
    {
        return [
            'platform' => DependencyKind::Hard,
            'automation' => DependencyKind::Hard,
            'notifications' => DependencyKind::Hard,
            'contacts' => DependencyKind::Hard,
            'activities' => DependencyKind::Hard,
            'communications' => DependencyKind::Hard,
            'pipelines' => DependencyKind::Hard,
            'leads' => DependencyKind::Hard,
        ];
    }
}
