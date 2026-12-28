<?php

namespace App\Modules\Reporting\Automation;

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Contracts\RecurringTrigger;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Reporting\Data\Settings\ReportSummarySettings;
use App\Modules\Reporting\Enums\SummaryFrequency;
use App\Modules\Reporting\ReportingModule;
use Carbon\CarbonImmutable;

/**
 * The recurring trigger of the report email (DES-0024, #63): every week or
 * month at the time of `reporting.summary`.
 */
class ReportSummaryTrigger implements RecurringTrigger
{
    public const string KEY = 'reporting.summary_due';

    public function __construct(private readonly Settings $settings) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('Every week or month at the time of the report email');
    }

    public function module(): string
    {
        return ReportingModule::key();
    }

    public function nextOccurrence(CarbonImmutable $after, Clock $clock): CarbonImmutable
    {
        $settings = $this->settings->get(ReportSummarySettings::class);
        $today = $clock->localDate($after);
        $occurrence = $clock->atLocalTime($this->dayOnOrAfter($today, $settings, $clock), $settings->send_at);

        return $occurrence->greaterThan($after)
            ? $occurrence
            : $clock->atLocalTime($this->dayOnOrAfter($clock->addDays($today, 1), $settings, $clock), $settings->send_at);
    }

    private function dayOnOrAfter(string $day, ReportSummarySettings $settings, Clock $clock): string
    {
        if ($settings->frequency === SummaryFrequency::Weekly) {
            return $clock->addDays($day, ($settings->weekday - $clock->weekdayOf($day) + 7) % 7);
        }

        $date = CarbonImmutable::parse($day, 'UTC');

        return $date->day === 1 ? $day : $date->startOfMonth()->addMonth()->toDateString();
    }
}
