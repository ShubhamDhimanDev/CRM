<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Data\BookingWindow;
use App\Modules\Scheduling\Data\Settings\BookingWindowsSettings;
use App\Modules\Scheduling\Data\Settings\BusinessHoursSettings;

/**
 * The booking windows of a day (DES-0010 B2): from opening time, one after
 * the other until closing time, where the last one may be shorter. None on a
 * closed day.
 *
 * The windows are made from local times, so they stay the same on the days
 * the clock changes. A window that does not exist then is left out.
 */
class WindowGrid
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  string  $date  `Y-m-d`
     * @return list<BookingWindow>
     */
    public function on(string $date): array
    {
        $rules = $this->settings->get(BookingWindowsSettings::class);
        $clock = Clock::fromSettings($this->settings);
        $hours = $this->settings->get(BusinessHoursSettings::class)->on($clock->weekdayOf($date));

        if ($hours === null || in_array($date, $rules->closed_dates, true)) {
            return [];
        }

        $close = $this->minutes($hours['close']);
        $windows = [];

        for ($minute = $this->minutes($hours['open']); $minute < $close; $minute += $rules->length_minutes) {
            $start = $this->time($minute);
            $end = $this->time(min($minute + $rules->length_minutes, $close));
            $startsAt = $clock->atLocalTime($date, $start);
            $endsAt = $clock->atLocalTime($date, $end);

            if ($clock->toLocal($startsAt)->format('H:i') === $start && $startsAt->lessThan($endsAt)) {
                $windows[] = new BookingWindow($date, $start, $end, $startsAt, $endsAt);
            }
        }

        return $windows;
    }

    private function minutes(string $time): int
    {
        return 60 * (int) substr($time, 0, 2) + (int) substr($time, 3, 2);
    }

    private function time(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
