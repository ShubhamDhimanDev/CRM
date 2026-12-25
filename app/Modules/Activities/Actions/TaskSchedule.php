<?php

namespace App\Modules\Activities\Actions;

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;

/**
 * Due times in the install timezone, stored in UTC (DES-0007 "Timeline and
 * tasks"): a task without a time is due at the last second of its day.
 */
class TaskSchedule
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * The moment behind a form's date and optional time.
     *
     * @param  string|null  $date  `Y-m-d`
     * @param  string|null  $time  `H:i`
     */
    public function fromForm(?string $date, ?string $time): ?CarbonImmutable
    {
        if ($date === null) {
            return null;
        }

        $local = CarbonImmutable::parse($date.' '.($time ?? '00:00'), $this->timezone());

        return $time === null ? $this->endOfDay($local) : $local->utc();
    }

    /**
     * The last second of the moment's day.
     */
    public function endOfDay(CarbonImmutable $moment): CarbonImmutable
    {
        return $moment->setTimezone($this->timezone())->setTime(23, 59, 59)->utc();
    }

    public function local(CarbonImmutable $moment): CarbonImmutable
    {
        return $moment->setTimezone($this->timezone());
    }

    private function timezone(): string
    {
        return $this->settings->get(RegionalSettings::class)->timezone;
    }
}
