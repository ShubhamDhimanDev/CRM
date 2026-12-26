<?php

namespace App\Modules\Scheduling\Automation;

use App\Modules\Automation\Contracts\Trigger;
use App\Modules\Scheduling\Events\BookingCancelled;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\SchedulingModule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule trigger "a booked job is cancelled" (DES-0010 "Reminders"). A job
 * whose time had passed does not fire it: the customer has nothing to know.
 */
class BookingCancelledTrigger implements Trigger
{
    public function key(): string
    {
        return 'scheduling.booking_cancelled';
    }

    public function label(): string
    {
        return __('A booked job is cancelled');
    }

    public function module(): string
    {
        return SchedulingModule::key();
    }

    public function event(): string
    {
        return BookingCancelled::class;
    }

    public function subject(object $event): ?Model
    {
        $booking = $event instanceof BookingCancelled ? Booking::query()->find($event->bookingId) : null;

        return $booking === null || $booking->starts_at->lessThan($booking->cancelled_at ?? now()) ? null : $booking;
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
