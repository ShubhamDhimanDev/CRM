<?php

namespace App\Modules\Scheduling\Automation;

use App\Modules\Automation\Contracts\Trigger;
use App\Modules\Scheduling\Events\BookingRescheduled;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\SchedulingModule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule trigger "a booked job is moved" (DES-0010 "Reminders") to another
 * time; another technician at the same time does not fire it.
 */
class BookingRescheduledTrigger implements Trigger
{
    public function key(): string
    {
        return 'scheduling.booking_rescheduled';
    }

    public function label(): string
    {
        return __('A booked job is moved to another time');
    }

    public function module(): string
    {
        return SchedulingModule::key();
    }

    public function event(): string
    {
        return BookingRescheduled::class;
    }

    public function subject(object $event): ?Model
    {
        return $event instanceof BookingRescheduled && $event->timeChanged ? Booking::query()->find($event->bookingId) : null;
    }

    public function anchors(): array
    {
        return [];
    }

    public function anchorLabel(string $anchor): string
    {
        return $anchor;
    }

    public function anchorTime(Model $subject, string $anchor): ?CarbonImmutable
    {
        return null;
    }
}
