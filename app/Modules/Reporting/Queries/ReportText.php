<?php

namespace App\Modules\Reporting\Queries;

use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Reporting\Data\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Number;

/**
 * The figures of a report as people read them, in the locale of the install:
 * for the PDF and the email. A dash stands for "nothing to work it out from".
 */
class ReportText
{
    public const string NOTHING = '-';

    public function __construct(
        private readonly Settings $settings,
        private readonly MoneyFormatter $formatter,
    ) {}

    /**
     * Such as "22 Dec 2026 - 28 Dec 2026".
     */
    public function period(ReportPeriod $period): string
    {
        $day = fn (string $date): string => CarbonImmutable::parse($date, 'UTC')
            ->settings(['locale' => $this->regional()->locale])
            ->isoFormat('ll');

        return $period->firstDay === $period->lastDay
            ? $day($period->firstDay)
            : $day($period->firstDay).' - '.$day($period->lastDay);
    }

    public function count(int $count): string
    {
        return (string) Number::format($count, locale: $this->regional()->locale);
    }

    /**
     * @param  float|null  $share  From 0 to 1
     */
    public function percent(?float $share): string
    {
        return $share === null ? self::NOTHING : (string) Number::percentage($share * 100, maxPrecision: 1, locale: $this->regional()->locale);
    }

    /**
     * To the minute, or to the hour from a day on.
     */
    public function duration(?int $seconds): string
    {
        if ($seconds === null) {
            return self::NOTHING;
        }

        $minutes = max(1, (int) round($seconds / 60));
        $hours = intdiv($minutes, 60);

        return match (true) {
            $minutes < 60 => __(':minutes min', ['minutes' => $minutes]),
            $hours < 24 => __(':hours h :minutes min', ['hours' => $hours, 'minutes' => $minutes % 60]),
            default => __(':days d :hours h', ['days' => intdiv($hours, 24), 'hours' => $hours % 24]),
        };
    }

    /**
     * How many times something was won back, such as "4.2x".
     */
    public function times(?float $times): string
    {
        return $times === null ? self::NOTHING : Number::format($times, maxPrecision: 2, locale: $this->regional()->locale).'x';
    }

    /**
     * Without a currency sign while the install has no currency yet.
     */
    public function money(?Money $amount): string
    {
        if ($amount === null) {
            return self::NOTHING;
        }

        return $this->regional()->currency === null ? $amount->toDecimalString(2) : $this->formatter->format($amount);
    }

    private function regional(): RegionalSettings
    {
        return $this->settings->get(RegionalSettings::class);
    }
}
