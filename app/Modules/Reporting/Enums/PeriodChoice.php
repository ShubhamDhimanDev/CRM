<?php

namespace App\Modules\Reporting\Enums;

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Reporting\Data\ReportPeriod;
use Carbon\CarbonImmutable;

/**
 * The periods a report offers. Weeks run from Monday to Sunday, and a period
 * that is still running ends today.
 */
enum PeriodChoice: string
{
    case LastWeek = 'last_week';
    case LastThirtyDays = 'last_30_days';
    case ThisMonth = 'this_month';
    case LastMonth = 'last_month';
    case ThisYear = 'this_year';
    case LastYear = 'last_year';
    case Custom = 'custom';

    public const self DEFAULT = self::LastThirtyDays;

    public function label(): string
    {
        return match ($this) {
            self::LastWeek => __('Last week'),
            self::LastThirtyDays => __('Last 30 days'),
            self::ThisMonth => __('This month'),
            self::LastMonth => __('Last month'),
            self::ThisYear => __('This year'),
            self::LastYear => __('Last year'),
            self::Custom => __('Own dates'),
        };
    }

    /**
     * @param  string|null  $from  `Y-m-d`, for own dates
     * @param  string|null  $to  `Y-m-d`, for own dates, included
     */
    public function period(Clock $clock, ?string $from = null, ?string $to = null): ReportPeriod
    {
        $today = $clock->localDate($clock->now());
        $day = CarbonImmutable::parse($today, 'UTC');
        $monday = $day->startOfWeek(CarbonImmutable::MONDAY);
        $lastMonth = $day->startOfMonth()->subMonth();
        $lastYear = $day->startOfYear()->subYear();

        [$first, $last] = match ($this) {
            self::LastWeek => [$monday->subWeek()->toDateString(), $monday->subDay()->toDateString()],
            self::LastThirtyDays => [$clock->addDays($today, -29), $today],
            self::ThisMonth => [$day->startOfMonth()->toDateString(), $today],
            self::LastMonth => [$lastMonth->toDateString(), $lastMonth->endOfMonth()->toDateString()],
            self::ThisYear => [$day->startOfYear()->toDateString(), $today],
            self::LastYear => [$lastYear->toDateString(), $lastYear->endOfYear()->toDateString()],
            self::Custom => [$from ?? $today, $to ?? $today],
        };

        return ReportPeriod::days($clock, $first, $last);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $choice): array => ['value' => $choice->value, 'label' => $choice->label()], self::cases());
    }
}
