<?php

namespace App\Modules\Scheduling\Automation;

use App\Modules\Automation\Contracts\Condition;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\SchedulingModule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "the job is still booked" (DES-0010 "Reminder guard").
 * A step timed by the start of the job also needs that start unchanged, so a
 * reminder for the old time never goes out (B7), and no technician on the way,
 * so no reminder follows the news that they are coming (DES-0029).
 */
class BookingIsScheduled implements Condition
{
    public function key(): string
    {
        return 'scheduling.booking_is_scheduled';
    }

    public function label(): string
    {
        return __('The job is still booked');
    }

    public function module(): string
    {
        return SchedulingModule::key();
    }

    public function paramRules(): array
    {
        return [];
    }

    public function passes(Model $subject, array $params, array $context): bool
    {
        if (! $subject instanceof Booking || $subject->status !== BookingStatus::Scheduled) {
            return false;
        }

        $plannedFor = ($context['anchor'] ?? null) === BookingCreatedTrigger::STARTS_AT ? ($context['anchor_at'] ?? null) : null;

        if (! is_string($plannedFor)) {
            return true;
        }

        $isReminderTooLate = $subject->on_the_way_at !== null && $subject->starts_at->isFuture();

        return ! $isReminderTooLate && $subject->starts_at->equalTo(CarbonImmutable::parse($plannedFor));
    }
}
