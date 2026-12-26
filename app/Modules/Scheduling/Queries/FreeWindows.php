<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Data\BookingWindow;
use App\Modules\Scheduling\Data\FreeWindow;
use App\Modules\Scheduling\Data\Settings\BookingWindowsSettings;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\Models\TechnicianBlock;
use Illuminate\Support\Collection;

/**
 * The windows that can still be booked (DES-0010 "Availability"): business
 * hours and closed dates, less the blocks and scheduled bookings of each
 * technician, and never sooner than the lead time. It shows what is free;
 * `Actions\ReserveSlot` decides under a lock.
 */
class FreeWindows
{
    /**
     * The longest range that is looked at.
     */
    public const int DAYS_MAX = 31;

    public function __construct(
        private readonly Settings $settings,
        private readonly WindowGrid $grid,
        private readonly TechnicianTimes $times,
    ) {}

    /**
     * @param  string  $from  `Y-m-d`
     * @param  string  $to  `Y-m-d`, included
     * @param  list<int>|null  $technicianIds  User ids; null for everybody who can be booked
     * @param  int|null  $exceptBookingId  A booking that is being moved, so its own time counts as free
     * @return list<FreeWindow> By day, then technician, then time
     */
    public function handle(string $from, string $to, ?array $technicianIds = null, ?int $exceptBookingId = null): array
    {
        $clock = Clock::fromSettings($this->settings);
        $rules = $this->settings->get(BookingWindowsSettings::class);
        $earliest = $clock->now()->addMinutes($rules->lead_time_minutes);
        $windows = [];

        for ($date = $from, $days = 0; $date <= $to && $days < self::DAYS_MAX; $date = $clock->addDays($date, 1), $days++) {
            foreach ($this->grid->on($date) as $window) {
                if ($window->startsAt->greaterThanOrEqualTo($earliest)) {
                    $windows[$date][] = $window;
                }
            }
        }

        $technicians = $this->technicians($technicianIds);

        if ($windows === [] || $technicians === []) {
            return [];
        }

        $start = $clock->startOfLocalDay($from);
        $end = $clock->startOfLocalDay($clock->addDays($to, 1));
        $bookings = $this->times->bookings($technicians, $start, $end, $exceptBookingId)->get(['id', 'technician_id', 'starts_at', 'ends_at'])->groupBy('technician_id');
        $blocks = $this->times->blocks($technicians, $start, $end)->get(['id', 'user_id', 'starts_at', 'ends_at'])->groupBy('user_id');
        $free = [];

        foreach ($windows as $ofDay) {
            foreach ($technicians as $technicianId) {
                foreach ($ofDay as $window) {
                    $remaining = $this->remaining($window, $rules->capacity_per_technician, $bookings->get($technicianId) ?? collect(), $blocks->get($technicianId) ?? collect());

                    if ($remaining > 0) {
                        $free[] = new FreeWindow($window, $technicianId, $remaining);
                    }
                }
            }
        }

        return $free;
    }

    /**
     * How many more jobs fit into the window.
     *
     * @param  Collection<int, Booking>  $bookings
     * @param  Collection<int, TechnicianBlock>  $blocks
     */
    public function remaining(BookingWindow $window, int $capacity, Collection $bookings, Collection $blocks): int
    {
        if ($blocks->contains(fn (TechnicianBlock $block): bool => $window->overlaps($block->starts_at, $block->ends_at))) {
            return 0;
        }

        $taken = $bookings->filter(fn (Booking $booking): bool => $window->overlaps($booking->starts_at, $booking->ends_at))->count();

        return max(0, $capacity - $taken);
    }

    /**
     * @param  list<int>|null  $technicianIds
     * @return list<int>
     */
    private function technicians(?array $technicianIds): array
    {
        $ids = Technician::query()
            ->bookable()
            ->when($technicianIds !== null, fn ($query) => $query->whereIn('user_id', $technicianIds ?? []))
            ->orderBy('position')
            ->orderBy('id')
            ->pluck('user_id');

        return array_values($ids->all());
    }
}
