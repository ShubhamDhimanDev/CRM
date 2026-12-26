<?php

namespace App\Modules\Automation\Contracts;

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * The install's time rules (DES-0008 "Offsets, timezone and business
 * days"): every stored time is UTC, local dates and times are in the
 * install timezone (`platform.regional.timezone`), and business days are
 * `platform.regional.business_days`.
 *
 * Resolve it from the container (`app(Clock::class)`) for the current
 * settings; it is built per resolution, so a timezone change applies to the
 * next job or request. Every method returns a UTC instant unless it says
 * otherwise.
 *
 * A date argument is a local calendar date: a `Y-m-d` string, or an
 * instant whose local date is used. A local time that does not exist (the
 * clock springs forward over it) moves forward to the first valid minute;
 * one that exists twice (the clock falls back) is its first occurrence.
 */
final class Clock
{
    private readonly DateTimeZone $zone;

    /**
     * @var list<int>
     */
    private readonly array $businessDays;

    /**
     * @param  string  $timezone  IANA, for example `Australia/Sydney`
     * @param  list<int>  $businessDays  ISO weekdays, 1 (Monday) to 7 (Sunday); none means every day
     *
     * @throws InvalidArgumentException when the timezone is unknown
     */
    public function __construct(string $timezone, array $businessDays = [1, 2, 3, 4, 5])
    {
        if (! in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true) && $timezone !== 'UTC') {
            throw new InvalidArgumentException("Unknown timezone [{$timezone}].");
        }

        $this->zone = new DateTimeZone($timezone);
        $days = array_values(array_unique(array_filter($businessDays, fn (int $day): bool => $day >= 1 && $day <= 7)));
        $this->businessDays = $days === [] ? [1, 2, 3, 4, 5, 6, 7] : $days;
    }

    /**
     * The clock of the install's regional settings.
     */
    public static function fromSettings(Settings $settings): self
    {
        $regional = $settings->get(RegionalSettings::class);

        return new self($regional->timezone, $regional->business_days);
    }

    /**
     * The install timezone (IANA).
     */
    public function timezone(): string
    {
        return $this->zone->getName();
    }

    /**
     * The current instant in UTC.
     */
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC');
    }

    /**
     * The instant in the install timezone (same instant, local wall clock).
     */
    public function toLocal(CarbonInterface $instant): CarbonImmutable
    {
        return CarbonImmutable::instance($instant)->setTimezone($this->zone);
    }

    /**
     * The local calendar date of a date argument, as `Y-m-d`.
     */
    public function localDate(CarbonInterface|string $date): string
    {
        if (is_string($date)) {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC');

            if ($parsed === null || $parsed->format('Y-m-d') !== $date) {
                throw new InvalidArgumentException("[{$date}] is not a date in the format Y-m-d.");
            }

            return $date;
        }

        return $this->toLocal($date)->format('Y-m-d');
    }

    /**
     * The first instant of the local day.
     */
    public function startOfLocalDay(CarbonInterface|string $date): CarbonImmutable
    {
        return $this->atLocalTime($date, '00:00');
    }

    /**
     * The instant of the local wall-clock time on the local date.
     *
     * @param  string  $time  `HH:MM` or `HH:MM:SS`, 24-hour
     *
     * @throws InvalidArgumentException when the date or time is malformed
     */
    public function atLocalTime(CarbonInterface|string $date, string $time): CarbonImmutable
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $time, $parts) !== 1) {
            throw new InvalidArgumentException("[{$time}] is not a time in the format HH:MM.");
        }

        $wall = $this->localDate($date).' '.$parts[1].':'.$parts[2].':'.($parts[3] ?? '00');
        $wallTimestamp = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $wall, 'UTC')?->getTimestamp()
            ?? throw new InvalidArgumentException("[{$wall}] is not a valid local time.");

        $matches = [];

        foreach ($this->offsetsAround($wallTimestamp) as $offset) {
            $timestamp = $wallTimestamp - $offset;

            if (CarbonImmutable::createFromTimestamp($timestamp, $this->zone)->format('Y-m-d H:i:s') === $wall) {
                $matches[] = $timestamp;
            }
        }

        $timestamp = $matches === [] ? $this->endOfGap($wallTimestamp) : min($matches);

        return CarbonImmutable::createFromTimestamp($timestamp, 'UTC');
    }

    /**
     * Whether the local date is a business day.
     */
    public function isBusinessDay(CarbonInterface|string $date): bool
    {
        return in_array($this->weekdayOf($date), $this->businessDays, true);
    }

    /**
     * The ISO weekday of the local date, 1 (Monday) to 7 (Sunday).
     */
    public function weekdayOf(CarbonInterface|string $date): int
    {
        return $this->weekday($this->localDate($date));
    }

    /**
     * The local date the given number of calendar days later (earlier when negative), as `Y-m-d`.
     */
    public function addDays(CarbonInterface|string $date, int $days): string
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $this->localDate($date), 'UTC')
            ?->addDays($days)
            ->format('Y-m-d') ?? throw new InvalidArgumentException('The date could not be read.');
    }

    /**
     * The local date the given number of business days later (earlier when
     * negative), counting only business days, as `Y-m-d`. Zero returns the
     * date itself, business day or not.
     *
     * Full weeks are skipped at once, all but the last business days, which
     * are walked one by one so the result is always a business day.
     */
    public function addBusinessDays(CarbonInterface|string $date, int $days): string
    {
        $current = $this->localDate($date);

        if ($days === 0) {
            return $current;
        }

        $step = $days < 0 ? -1 : 1;
        $perWeek = count($this->businessDays);
        $fullWeeks = intdiv(abs($days) - 1, $perWeek);
        $current = $this->addDays($current, $step * 7 * $fullWeeks);

        for ($remaining = abs($days) - $fullWeeks * $perWeek; $remaining > 0;) {
            $current = $this->addDays($current, $step);

            if ($this->isBusinessDay($current)) {
                $remaining--;
            }
        }

        return $current;
    }

    /**
     * The local day as UTC instants: its first instant and the first instant
     * of the next day (exclusive), for "today" queries.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function localDayBounds(CarbonInterface|string $date): array
    {
        $day = $this->localDate($date);

        return [$this->startOfLocalDay($day), $this->startOfLocalDay($this->addDays($day, 1))];
    }

    /**
     * The ISO weekday of a `Y-m-d` date, 1 (Monday) to 7 (Sunday).
     */
    private function weekday(string $date): int
    {
        return (int) (CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC')?->format('N') ?? 0);
    }

    /**
     * The UTC offsets (seconds) the timezone uses within two days of the wall-clock time.
     *
     * @return list<int>
     */
    private function offsetsAround(int $wallTimestamp): array
    {
        $transitions = $this->zone->getTransitions($wallTimestamp - 2 * 86400, $wallTimestamp + 2 * 86400) ?: [];
        $offsets = array_map(fn (array $transition): int => (int) $transition['offset'], $transitions);

        return $offsets === [] ? [$this->zone->getOffset(CarbonImmutable::createFromTimestamp($wallTimestamp, 'UTC'))] : array_values(array_unique($offsets));
    }

    /**
     * The first instant after a skipped wall-clock time: the moment the
     * clock sprang forward over it.
     */
    private function endOfGap(int $wallTimestamp): int
    {
        $transitions = $this->zone->getTransitions($wallTimestamp - 2 * 86400, $wallTimestamp + 2 * 86400) ?: [];

        for ($index = 1; $index < count($transitions); $index++) {
            $before = (int) $transitions[$index - 1]['offset'];
            $after = (int) $transitions[$index]['offset'];
            $at = (int) $transitions[$index]['ts'];

            if ($after > $before && $at + $before <= $wallTimestamp && $wallTimestamp < $at + $after) {
                return $at;
            }
        }

        return CarbonImmutable::createFromTimestamp($wallTimestamp, 'UTC')->shiftTimezone($this->zone)->getTimestamp();
    }
}
