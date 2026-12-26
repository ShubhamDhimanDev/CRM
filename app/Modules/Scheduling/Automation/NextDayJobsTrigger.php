<?php

namespace App\Modules\Scheduling\Automation;

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Contracts\RecurringTrigger;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Data\Settings\TechnicianDigestSettings;
use App\Modules\Scheduling\SchedulingModule;
use Carbon\CarbonImmutable;

/**
 * The recurring trigger of the job lists (DES-0010 "Reminders"): every day at
 * the time of `scheduling.technician_digest`. Before a day without jobs
 * nobody gets a list, so closed days need no rule of their own.
 */
class NextDayJobsTrigger implements RecurringTrigger
{
    public function __construct(private readonly Settings $settings) {}

    public function key(): string
    {
        return 'scheduling.next_day_jobs';
    }

    public function label(): string
    {
        return __('Every day at the time of the job list');
    }

    public function module(): string
    {
        return SchedulingModule::key();
    }

    public function nextOccurrence(CarbonImmutable $after, Clock $clock): CarbonImmutable
    {
        $time = $this->settings->get(TechnicianDigestSettings::class)->send_at;
        $today = $clock->localDate($after);
        $occurrence = $clock->atLocalTime($today, $time);

        return $occurrence->greaterThan($after) ? $occurrence : $clock->atLocalTime($clock->addDays($today, 1), $time);
    }
}
