<?php

namespace App\Modules\Scheduling\Queries;

use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\Models\TechnicianBlock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One day or week of the calendar (DES-0010 "Calendar"): the bookings the
 * user can see, and for those who can book also when a technician is busy
 * with a job they cannot see (B9) and what is free.
 *
 * @phpstan-type CalendarEntry array{technicianId: int, date: string, startsAt: string, window: string|null}
 */
class CalendarRange
{
    public function __construct(
        private readonly Settings $settings,
        private readonly RecordVisibility $visibility,
        private readonly WindowChoices $choices,
        private readonly BookingTimes $times,
    ) {}

    /**
     * @param  'day'|'week'  $view
     * @param  string|null  $date  `Y-m-d`; null for today
     * @param  list<int>  $technicianIds  Only these; empty for everybody
     * @return array<string, mixed>
     */
    public function handle(User $user, string $view, ?string $date, array $technicianIds, bool $withCancelled): array
    {
        $clock = Clock::fromSettings($this->settings);
        $today = $clock->localDate($clock->now());
        $date ??= $today;
        $from = $view === 'week' ? $this->startOfWeek($clock, $date) : $date;
        $to = $view === 'week' ? $clock->addDays($from, 6) : $date;
        $step = $view === 'week' ? 7 : 1;
        $start = $clock->startOfLocalDay($from);
        $end = $clock->startOfLocalDay($clock->addDays($to, 1));

        $canBook = $user->can(Booking::CREATE_PERMISSION);
        $seesEveryone = $canBook || $this->visibility->scopeFor($user, Booking::VIEW_PERMISSION) !== VisibilityScope::Own;
        $bookings = $this->bookings($user, $start, $end, $withCancelled);
        $technicians = $this->technicians($user, $seesEveryone, $bookings);
        $shown = array_values(array_filter(
            $technicians->map(fn (User $technician): int => $technician->id)->all(),
            fn (int $id): bool => $technicianIds === [] || in_array($id, $technicianIds, true),
        ));

        return [
            'view' => $view,
            'date' => $date,
            'today' => $today,
            'previous' => $clock->addDays($date, -$step),
            'next' => $clock->addDays($date, $step),
            'label' => $from === $to ? $this->times->day($from) : $this->times->day($from).' - '.$this->times->day($to),
            'days' => $this->choices->days($from, $to),
            'technicians' => array_values($technicians->map(fn (User $technician): array => [
                'id' => $technician->id,
                'name' => $technician->name,
                'colour' => $this->colour($technician),
            ])->all()),
            'shown' => $shown,
            'withCancelled' => $withCancelled,
            'bookings' => array_values($bookings
                ->whereIn('technician_id', $shown)
                ->map(fn (Booking $booking): array => [
                    ...$this->entry($booking),
                    'id' => $booking->id,
                    'status' => $booking->status->value,
                    'title' => $booking->deal->title,
                    'contact' => $booking->contact->display_name,
                    'locality' => $booking->locality,
                ])
                ->all()),
            'busy' => $canBook ? $this->busy($bookings, $shown, $start, $end) : [],
            'blocks' => $this->blocks($clock, $shown, $from, $to, $user->can(Technician::UPDATE_PERMISSION)),
            'free' => $canBook ? $this->choices->free($from, $to, $shown) : [],
        ];
    }

    private function startOfWeek(Clock $clock, string $date): string
    {
        $firstDay = $this->settings->get(RegionalSettings::class)->week_starts_on;

        return $clock->addDays($date, -(($clock->weekdayOf($date) - $firstDay + 7) % 7));
    }

    /**
     * @return Collection<int, Booking>
     */
    private function bookings(User $user, CarbonImmutable $start, CarbonImmutable $end, bool $withCancelled): Collection
    {
        return Booking::query()
            ->visibleTo($user, Booking::VIEW_PERMISSION)
            ->whereIn('status', $withCancelled ? BookingStatus::cases() : [BookingStatus::Scheduled, BookingStatus::Completed])
            ->where('starts_at', '>=', $start)
            ->where('starts_at', '<', $end)
            ->with(['deal:id,title,deleted_at', 'contact:id,display_name,deleted_at'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Who has a row: everybody who can be booked and everybody with a job the
     * user can see; for somebody who sees only their own jobs, themselves.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return Collection<int, User>
     */
    private function technicians(User $user, bool $seesEveryone, Collection $bookings): Collection
    {
        $bookable = Technician::query()->bookable()->when(! $seesEveryone, fn ($query) => $query->where('user_id', $user->id))->pluck('user_id');

        return User::query()
            ->leftJoin('technicians', 'technicians.user_id', '=', 'users.id')
            ->whereIn('users.id', $bookable->merge($bookings->pluck('technician_id'))->unique()->values())
            ->orderByRaw('technicians.position is null')
            ->orderBy('technicians.position')
            ->orderBy('users.id')
            ->get(['users.id', 'users.name', 'technicians.colour as technician_colour']);
    }

    private function colour(User $technician): ?string
    {
        $colour = $technician->getAttribute('technician_colour');

        return is_string($colour) ? $colour : null;
    }

    /**
     * When the technicians have a job the user cannot see (B9).
     *
     * @param  Collection<int, Booking>  $visible
     * @param  list<int>  $technicianIds
     * @return list<CalendarEntry>
     */
    private function busy(Collection $visible, array $technicianIds, CarbonImmutable $start, CarbonImmutable $end): array
    {
        return array_values(Booking::query()
            ->whereIn('technician_id', $technicianIds)
            ->whereIn('status', [BookingStatus::Scheduled, BookingStatus::Completed])
            ->where('starts_at', '>=', $start)
            ->where('starts_at', '<', $end)
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get(['id', 'technician_id', 'starts_at', 'ends_at', 'local_date'])
            ->whereNotIn('id', $visible->pluck('id'))
            ->map(fn (Booking $booking): array => $this->entry($booking))
            ->all());
    }

    /**
     * When the technicians are away, for each day of it. Why is told only to
     * those who enter it.
     *
     * @param  list<int>  $technicianIds
     * @return list<array{technicianId: int, date: string, startsAt: string, window: string|null, reason: string|null}>
     */
    private function blocks(Clock $clock, array $technicianIds, string $from, string $to, bool $withReason): array
    {
        $start = $clock->startOfLocalDay($from);
        $end = $clock->startOfLocalDay($clock->addDays($to, 1));
        $entries = [];

        $blocks = TechnicianBlock::query()
            ->whereIn('user_id', $technicianIds)
            ->where('starts_at', '<', $end)
            ->where('starts_at', '>=', $start->subDays(TechnicianBlock::DAYS_MAX + 1))
            ->where('ends_at', '>', $start)
            ->orderBy('starts_at')
            ->get();

        foreach ($blocks as $block) {
            for ($date = $from; $date <= $to; $date = $clock->addDays($date, 1)) {
                [$dayStart, $dayEnd] = $clock->localDayBounds($date);
                $blockStart = $block->starts_at->max($dayStart);
                $blockEnd = $block->ends_at->min($dayEnd);

                if ($blockStart->lessThan($blockEnd)) {
                    $isWholeDay = $blockStart->equalTo($dayStart) && $blockEnd->equalTo($dayEnd);
                    $entries[] = [
                        'technicianId' => $block->user_id,
                        'date' => $date,
                        'startsAt' => $blockStart->toIso8601String(),
                        'window' => $isWholeDay ? null : $this->times->window($blockStart, $blockEnd),
                        'reason' => $withReason ? $block->reason : null,
                    ];
                }
            }
        }

        return $entries;
    }

    /**
     * @return CalendarEntry
     */
    private function entry(Booking $booking): array
    {
        return [
            'technicianId' => $booking->technician_id,
            'date' => $booking->local_date,
            'startsAt' => $booking->starts_at->toIso8601String(),
            'window' => $this->times->window($booking->starts_at, $booking->ends_at),
        ];
    }
}
