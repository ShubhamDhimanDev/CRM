<?php

namespace App\Modules\Reporting\Data;

use App\Modules\Automation\Contracts\Clock;
use Carbon\CarbonImmutable;

/**
 * A run of whole local days as UTC instants: from the first instant of
 * `firstDay` up to, but not including, the first instant after `lastDay`.
 */
final readonly class ReportPeriod
{
    /**
     * @param  string  $firstDay  `Y-m-d` in the install's timezone
     * @param  string  $lastDay  `Y-m-d` in the install's timezone, included
     */
    private function __construct(
        public string $firstDay,
        public string $lastDay,
        public CarbonImmutable $from,
        public CarbonImmutable $until,
    ) {}

    public static function days(Clock $clock, string $firstDay, string $lastDay): self
    {
        return new self($firstDay, $lastDay, $clock->startOfLocalDay($firstDay), $clock->localDayBounds($lastDay)[1]);
    }

    public static function today(Clock $clock): self
    {
        $today = $clock->localDate($clock->now());

        return self::days($clock, $today, $today);
    }

    /**
     * The last days, today included.
     */
    public static function lastDays(Clock $clock, int $days): self
    {
        $today = $clock->localDate($clock->now());

        return self::days($clock, $clock->addDays($today, 1 - $days), $today);
    }

    public static function thisMonth(Clock $clock): self
    {
        $month = CarbonImmutable::parse($clock->localDate($clock->now()), 'UTC');

        return self::days($clock, $month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString());
    }

    /**
     * The last calendar months, oldest first; the last one is the current month.
     *
     * @return list<self>
     */
    public static function lastMonths(Clock $clock, int $months): array
    {
        $current = CarbonImmutable::parse($clock->localDate($clock->now()), 'UTC')->startOfMonth();
        $periods = [];

        for ($ago = $months - 1; $ago >= 0; $ago--) {
            $month = $current->subMonthsNoOverflow($ago);
            $periods[] = self::days($clock, $month->toDateString(), $month->endOfMonth()->toDateString());
        }

        return $periods;
    }

    /**
     * The period to compare with: as many calendar months when this one is
     * whole months, otherwise as many days, right before it.
     */
    public function before(Clock $clock): self
    {
        $first = CarbonImmutable::parse($this->firstDay, 'UTC');
        $last = CarbonImmutable::parse($this->lastDay, 'UTC');

        if ($first->day === 1 && $last->isLastOfMonth()) {
            $months = ($last->year - $first->year) * 12 + $last->month - $first->month + 1;
            $start = $first->subMonths($months);
        } else {
            $start = $first->subDays((int) $first->diffInDays($last) + 1);
        }

        return self::days($clock, $start->toDateString(), $first->subDay()->toDateString());
    }
}
