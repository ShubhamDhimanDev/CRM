<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use Carbon\CarbonImmutable;

/**
 * Who has a vehicle at some time (DES-0022 "Dispatch"): a job is done with
 * the vehicle it names or else with the usual one of its technician.
 */
class VehicleUse
{
    /**
     * The name of another technician who has a job with the vehicle then.
     */
    public function by(int $vehicleId, CarbonImmutable $start, CarbonImmutable $end, int $exceptTechnicianId, int $exceptBookingId): ?string
    {
        return Booking::query()
            ->leftJoin('technicians', 'technicians.user_id', '=', 'bookings.technician_id')
            ->whereRaw('coalesce(bookings.vehicle_id, technicians.vehicle_id) = ?', [$vehicleId])
            ->where('bookings.status', BookingStatus::Scheduled)
            ->where('bookings.starts_at', '<', $end)
            // A booking never lasts longer than a day (DES-0010 B2).
            ->where('bookings.starts_at', '>=', $start->subDay())
            ->where('bookings.ends_at', '>', $start)
            ->where('bookings.technician_id', '!=', $exceptTechnicianId)
            ->where('bookings.id', '!=', $exceptBookingId)
            ->with('technician:id,name')
            ->orderBy('bookings.starts_at')
            ->first(['bookings.id', 'bookings.technician_id'])
            ?->technician->name;
    }
}
