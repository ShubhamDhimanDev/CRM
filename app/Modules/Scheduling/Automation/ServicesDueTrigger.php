<?php

namespace App\Modules\Scheduling\Automation;

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Contracts\RecurringTrigger;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Data\Settings\ServiceRemindersSettings;
use App\Modules\Scheduling\SchedulingModule;
use Carbon\CarbonImmutable;

/**
 * The recurring trigger of the service reminders (DES-0028): every day at the
 * time of `scheduling.service_reminders`.
 */
class ServicesDueTrigger implements RecurringTrigger
{
    public function __construct(private readonly Settings $settings) {}

    public function key(): string
    {
        return 'scheduling.services_due';
    }

    public function label(): string
    {
        return __('Every day at the time of the service reminders');
    }

    public function module(): string
    {
        return SchedulingModule::key();
    }

    public function nextOccurrence(CarbonImmutable $after, Clock $clock): CarbonImmutable
    {
        $time = $this->settings->get(ServiceRemindersSettings::class)->send_at;
        $today = $clock->localDate($after);
        $occurrence = $clock->atLocalTime($today, $time);

        return $occurrence->greaterThan($after) ? $occurrence : $clock->atLocalTime($clock->addDays($today, 1), $time);
    }
}
