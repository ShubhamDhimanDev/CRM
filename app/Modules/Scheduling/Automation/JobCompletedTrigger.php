<?php

namespace App\Modules\Scheduling\Automation;

use App\Modules\Automation\Contracts\Trigger;
use App\Modules\Scheduling\Events\JobCompleted;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\SchedulingModule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule trigger "a booked job is done" (DES-0025, #57).
 */
class JobCompletedTrigger implements Trigger
{
    public const string KEY = 'scheduling.job_completed';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('A booked job is done');
    }

    public function module(): string
    {
        return SchedulingModule::key();
    }

    public function event(): string
    {
        return JobCompleted::class;
    }

    public function subject(object $event): ?Model
    {
        return $event instanceof JobCompleted ? Booking::query()->find($event->bookingId) : null;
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
