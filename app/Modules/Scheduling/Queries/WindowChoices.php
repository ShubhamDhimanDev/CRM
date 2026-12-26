<?php

namespace App\Modules\Scheduling\Queries;

use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Data\BookingWindow;
use App\Modules\Scheduling\Data\FreeWindow;
use App\Modules\Scheduling\Data\Settings\BookingWindowsSettings;
use App\Modules\Scheduling\Models\Technician;

/**
 * The booking windows of some days as a page shows them, with which of them
 * each technician has free.
 *
 * @phpstan-type ChoiceDay array{date: string, label: string, isToday: bool, windows: list<array{start: string, startLabel: string, endLabel: string}>}
 * @phpstan-type FreeChoice array{technicianId: int, date: string, index: int}
 */
class WindowChoices
{
    /**
     * The days one page of the booking form shows.
     */
    private const int DAYS_SHOWN = 7;

    public function __construct(
        private readonly Settings $settings,
        private readonly WindowGrid $grid,
        private readonly FreeWindows $freeWindows,
        private readonly BookingTimes $times,
    ) {}

    /**
     * The choices of the booking form for a week from the day, never one that
     * is over.
     *
     * @param  string|null  $from  `Y-m-d`; null for today
     * @return array{from: string, previous: string|null, next: string, days: list<ChoiceDay>, free: list<FreeChoice>, technicians: list<array{id: int, name: string}>, maxWindows: int}
     */
    public function forForm(?string $from, ?int $exceptBookingId = null): array
    {
        $clock = Clock::fromSettings($this->settings);
        $today = $clock->localDate($clock->now());
        $from = max($from ?? $today, $today);
        $to = $clock->addDays($from, self::DAYS_SHOWN - 1);

        return [
            'from' => $from,
            'previous' => $from === $today ? null : max($today, $clock->addDays($from, -self::DAYS_SHOWN)),
            'next' => $clock->addDays($to, 1),
            'days' => $this->days($from, $to),
            'free' => $this->free($from, $to, null, $exceptBookingId),
            'technicians' => $this->technicians(),
            'maxWindows' => $this->settings->get(BookingWindowsSettings::class)->max_windows_per_booking,
        ];
    }

    /**
     * @param  string  $from  `Y-m-d`
     * @param  string  $to  `Y-m-d`, included
     * @return list<ChoiceDay>
     */
    public function days(string $from, string $to): array
    {
        $clock = Clock::fromSettings($this->settings);
        $today = $clock->localDate($clock->now());
        $days = [];

        for ($date = $from; $date <= $to; $date = $clock->addDays($date, 1)) {
            $days[] = [
                'date' => $date,
                'label' => $this->times->day($date),
                'isToday' => $date === $today,
                'windows' => array_map(fn (BookingWindow $window): array => [
                    'start' => $window->start,
                    'startLabel' => $this->times->time($window->startsAt),
                    'endLabel' => $this->times->time($window->endsAt),
                ], $this->grid->on($date)),
            ];
        }

        return $days;
    }

    /**
     * The free windows, each by its place in the windows of its day.
     *
     * @param  list<int>|null  $technicianIds
     * @return list<FreeChoice>
     */
    public function free(string $from, string $to, ?array $technicianIds = null, ?int $exceptBookingId = null): array
    {
        $places = [];

        return array_map(function (FreeWindow $free) use (&$places): array {
            $date = $free->window->date;
            $places[$date] ??= array_flip(array_map(fn (BookingWindow $window): string => $window->start, $this->grid->on($date)));

            return ['technicianId' => $free->technicianId, 'date' => $date, 'index' => $places[$date][$free->window->start]];
        }, $this->freeWindows->handle($from, $to, $technicianIds, $exceptBookingId));
    }

    /**
     * Who can be booked, in the order of the calendar.
     *
     * @return list<array{id: int, name: string}>
     */
    private function technicians(): array
    {
        return array_values(User::query()
            ->join('technicians', 'technicians.user_id', '=', 'users.id')
            ->whereIn('technicians.id', Technician::query()->bookable()->select('id'))
            ->orderBy('technicians.position')
            ->orderBy('technicians.id')
            ->get(['users.id', 'users.name'])
            ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
            ->all());
    }
}
