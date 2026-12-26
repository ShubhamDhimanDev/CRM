<?php

namespace App\Modules\Activities\Automation;

use App\Modules\Activities\ActivitiesModule;
use App\Modules\Activities\Data\Settings\AgendaSettings;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Contracts\RecurringTrigger;
use App\Modules\Platform\Contracts\Settings;
use Carbon\CarbonImmutable;

/**
 * The recurring trigger of the daily agenda (DES-0008 "Triggers", #30): every
 * business day at the time of `activities.agenda`.
 */
class DailyAgendaTrigger implements RecurringTrigger
{
    public function __construct(private readonly Settings $settings) {}

    public function key(): string
    {
        return 'activities.daily_agenda';
    }

    public function label(): string
    {
        return __('Every business day at the time of the daily agenda');
    }

    public function module(): string
    {
        return ActivitiesModule::key();
    }

    public function nextOccurrence(CarbonImmutable $after, Clock $clock): CarbonImmutable
    {
        $time = $this->settings->get(AgendaSettings::class)->send_at;
        $today = $clock->localDate($after);
        $occurrence = $clock->atLocalTime($today, $time);

        return $clock->isBusinessDay($today) && $occurrence->greaterThan($after)
            ? $occurrence
            : $clock->atLocalTime($clock->addBusinessDays($today, 1), $time);
    }
}
