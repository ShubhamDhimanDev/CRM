<?php

namespace App\Modules\Scheduling\Automation;

use App\Modules\Automation\Contracts\Trigger;
use App\Modules\Scheduling\Events\BookingCreated;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\SchedulingModule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule trigger "a job is booked" (DES-0010 "Reminders"). Its steps can be
 * timed by the start of the job; a move plans them again (B7).
 */
class BookingCreatedTrigger implements Trigger
{
    public const string KEY = 'scheduling.booking_created';

    public const string STARTS_AT = 'booking.starts_at';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('A job is booked');
    }

    public function module(): string
    {
        return SchedulingModule::key();
    }

    public function event(): string
    {
        return BookingCreated::class;
    }

    public function subject(object $event): ?Model
    {
        return $event instanceof BookingCreated ? Booking::query()->find($event->bookingId) : null;
    }

    public function anchors(): array
    {
        return [self::STARTS_AT];
    }

    public function anchorLabel(string $anchor): string
    {
        return __('the start of the job');
    }

    public function anchorTime(Model $subject, string $anchor): ?CarbonImmutable
    {
        return $subject instanceof Booking && $anchor === self::STARTS_AT ? $subject->starts_at : null;
    }
}
