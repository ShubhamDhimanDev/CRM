<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Scheduling\Models\Booking;
use Carbon\CarbonImmutable;

/**
 * Writes days and times of bookings the way the install does, in its
 * timezone: a job is at the customer's place, not where the reader is.
 */
class BookingTimes
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  string  $date  `Y-m-d`
     * @return string For example `Mon 28/12/2026`
     */
    public function day(string $date): string
    {
        $day = CarbonImmutable::parse($date, 'UTC');

        return __($day->format('D')).' '.$day->format($this->settings->get(RegionalSettings::class)->date_format->phpFormat());
    }

    /**
     * @return string For example `9:00 AM - 11:00 AM`
     */
    public function window(CarbonImmutable $startsAt, CarbonImmutable $endsAt): string
    {
        return $this->time($startsAt).' - '.$this->time($endsAt);
    }

    public function time(CarbonImmutable $moment): string
    {
        return Clock::fromSettings($this->settings)->toLocal($moment)->format($this->settings->get(RegionalSettings::class)->time_format->phpFormat());
    }

    /**
     * The day and time of a booking in one text.
     */
    public function of(Booking $booking): string
    {
        return $this->between($booking->local_date, $booking->starts_at, $booking->ends_at);
    }

    public function between(string $date, CarbonImmutable $startsAt, CarbonImmutable $endsAt): string
    {
        return $this->day($date).', '.$this->window($startsAt, $endsAt);
    }
}
