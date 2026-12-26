<?php

namespace App\Modules\Scheduling\Actions;

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Data\BookingSlot;
use App\Modules\Scheduling\Data\BookingWindow;
use App\Modules\Scheduling\Data\Settings\BookingWindowsSettings;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\Queries\FreeWindows;
use App\Modules\Scheduling\Queries\TechnicianTimes;
use App\Modules\Scheduling\Queries\WindowGrid;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Decides whether a slot can be booked (DES-0010 B2, B4). Call it first
 * inside the transaction that writes the booking: it locks the technician's
 * row, so two users cannot get the same window, and reads bookings and blocks
 * with a lock too, because MySQL would otherwise show those of the moment the
 * transaction started.
 */
class ReserveSlot
{
    public function __construct(
        private readonly Settings $settings,
        private readonly WindowGrid $grid,
        private readonly TechnicianTimes $times,
        private readonly FreeWindows $freeWindows,
    ) {}

    /**
     * @param  int|null  $alsoLock  The technician who has the booking now; locked in ascending order, so two moves cannot wait for each other
     * @param  int|null  $exceptBookingId  The booking being moved, whose own time counts as free
     * @return array{starts_at: CarbonImmutable, ends_at: CarbonImmutable}
     *
     * @throws ValidationException keyed `technician_id`, `window` or `windows`
     */
    public function handle(BookingSlot $slot, ?int $alsoLock = null, ?int $exceptBookingId = null): array
    {
        $userIds = array_values(array_unique([$slot->technicianId, $alsoLock ?? $slot->technicianId]));
        Technician::query()->whereIn('user_id', $userIds)->orderBy('user_id')->lockForUpdate()->get();

        if (! Technician::query()->bookable()->where('user_id', $slot->technicianId)->exists()) {
            throw ValidationException::withMessages(['technician_id' => __('This technician cannot be booked. Choose another one.')]);
        }

        $rules = $this->settings->get(BookingWindowsSettings::class);
        $windows = $this->windows($slot, $rules->max_windows_per_booking);
        $start = $windows[0]->startsAt;
        $end = $windows[count($windows) - 1]->endsAt;

        if ($start->lessThan(Clock::fromSettings($this->settings)->now()->addMinutes($rules->lead_time_minutes))) {
            throw ValidationException::withMessages(['window' => __('This time is too soon or already over. Choose a later one.')]);
        }

        $bookings = $this->times->bookings([$slot->technicianId], $start, $end, $exceptBookingId)->lockForUpdate()->get(['id', 'starts_at', 'ends_at']);
        $blocks = $this->times->blocks([$slot->technicianId], $start, $end)->lockForUpdate()->get(['id', 'starts_at', 'ends_at']);

        foreach ($windows as $window) {
            if ($this->freeWindows->remaining($window, $rules->capacity_per_technician, $bookings, $blocks) === 0) {
                throw ValidationException::withMessages(['window' => __('The technician is not free at this time any more. Choose another one.')]);
            }
        }

        return ['starts_at' => $start, 'ends_at' => $end];
    }

    /**
     * The windows of the slot, which follow each other.
     *
     * @return non-empty-list<BookingWindow>
     *
     * @throws ValidationException
     */
    private function windows(BookingSlot $slot, int $maximum): array
    {
        if ($slot->windows < 1 || $slot->windows > $maximum) {
            throw ValidationException::withMessages(['windows' => trans_choice('A job can take at most :count window.|A job can take at most :count windows.', $maximum, ['count' => $maximum])]);
        }

        $ofDay = $this->grid->on($slot->date);
        $first = array_search($slot->firstWindow, array_map(fn (BookingWindow $window): string => $window->start, $ofDay), true);

        if ($first === false) {
            throw ValidationException::withMessages(['window' => __('Nothing can be booked at this time. Choose another one.')]);
        }

        $windows = array_slice($ofDay, $first, $slot->windows);

        if ($windows === [] || count($windows) < $slot->windows) {
            throw ValidationException::withMessages(['windows' => __('The job would not end within the business hours. Choose an earlier time or fewer windows.')]);
        }

        return $windows;
    }
}
