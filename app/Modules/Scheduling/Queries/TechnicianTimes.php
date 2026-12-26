<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\TechnicianBlock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What takes up the time of technicians (DES-0010 "Overlap query"): their
 * scheduled bookings and their blocks. Both have a longest length, so each
 * query reads a short range of its index.
 */
class TechnicianTimes
{
    /**
     * The scheduled bookings that overlap the time.
     *
     * @param  list<int>  $technicianIds
     * @return Builder<Booking>
     */
    public function bookings(array $technicianIds, CarbonImmutable $start, CarbonImmutable $end, ?int $exceptBookingId = null): Builder
    {
        return Booking::query()
            ->whereIn('technician_id', $technicianIds)
            ->where('status', BookingStatus::Scheduled)
            ->where('starts_at', '<', $end)
            // A booking never lasts longer than a day (B2).
            ->where('starts_at', '>=', $start->subDay())
            ->where('ends_at', '>', $start)
            ->when($exceptBookingId !== null, fn (Builder $query): Builder => $query->whereKeyNot($exceptBookingId));
    }

    /**
     * The blocks that overlap the time.
     *
     * @param  list<int>  $technicianIds
     * @return Builder<TechnicianBlock>
     */
    public function blocks(array $technicianIds, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return TechnicianBlock::query()
            ->whereIn('user_id', $technicianIds)
            ->where('starts_at', '<', $end)
            ->where('starts_at', '>=', $start->subDays(TechnicianBlock::DAYS_MAX + 1))
            ->where('ends_at', '>', $start);
    }
}
