<?php

namespace App\Modules\Scheduling\Queries;

use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The jobs of technicians, still to do or done (DES-0010 "Technician list").
 */
class JobsOfTechnician
{
    private const int LATE_LISTED = 20;

    public function __construct(private readonly Settings $settings) {}

    /**
     * Who has a job on the day.
     *
     * @param  string  $day  `Y-m-d`
     * @return list<int> User ids
     */
    public function busyOn(string $day): array
    {
        $ids = $this->scheduledBetween($day, $day)->distinct()->orderBy('technician_id')->pluck('technician_id');

        return array_values($ids->all());
    }

    /**
     * The jobs of the technician on the day, in order.
     *
     * @param  string  $day  `Y-m-d`
     * @return Collection<int, Booking>
     */
    public function on(User $technician, string $day): Collection
    {
        return $this->between($technician, $day, $day);
    }

    /**
     * @param  string  $from  `Y-m-d`
     * @param  string  $to  `Y-m-d`, included
     * @return Collection<int, Booking>
     */
    public function between(User $technician, string $from, string $to): Collection
    {
        return $this->scheduledBetween($from, $to)
            ->where('technician_id', $technician->id)
            ->with(['deal', 'contact'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * The jobs of the technician on the day that are done, in order.
     *
     * @param  string  $day  `Y-m-d`
     * @return Collection<int, Booking>
     */
    public function doneOn(User $technician, string $day): Collection
    {
        return $this->withStatusBetween($day, $day, BookingStatus::Completed)
            ->where('technician_id', $technician->id)
            ->with(['deal', 'contact'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Jobs of earlier days nobody completed or cancelled, the latest first.
     *
     * @param  string  $day  `Y-m-d`
     * @return Collection<int, Booking>
     */
    public function lateBefore(User $technician, string $day): Collection
    {
        return Booking::query()
            ->where('technician_id', $technician->id)
            ->where('status', BookingStatus::Scheduled)
            ->where('starts_at', '<', Clock::fromSettings($this->settings)->startOfLocalDay($day))
            ->with(['deal', 'contact'])
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->limit(self::LATE_LISTED)
            ->get();
    }

    /**
     * @return Builder<Booking>
     */
    private function scheduledBetween(string $from, string $to): Builder
    {
        return $this->withStatusBetween($from, $to, BookingStatus::Scheduled);
    }

    /**
     * @return Builder<Booking>
     */
    private function withStatusBetween(string $from, string $to, BookingStatus $status): Builder
    {
        $clock = Clock::fromSettings($this->settings);

        return Booking::query()
            ->where('status', $status)
            ->where('starts_at', '>=', $clock->startOfLocalDay($from))
            ->where('starts_at', '<', $clock->startOfLocalDay($clock->addDays($to, 1)));
    }
}
