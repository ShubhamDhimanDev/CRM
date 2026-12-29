<?php

namespace App\Modules\Scheduling\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Data\Settings\BookingWindowsSettings;
use App\Modules\Scheduling\Events\BookingRescheduled;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\Models\Vehicle;
use App\Modules\Scheduling\Queries\TechnicianTimes;
use App\Modules\Scheduling\Queries\VehicleUse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives a job to a technician and a vehicle at the time it has (DES-0022
 * "Dispatch"). Unlike a move it also works right before and during the job,
 * and after the business hours changed. The customer gets no message, the
 * technicians do. The caller authorises `update` on the booking.
 */
class DispatchBooking
{
    public function __construct(
        private readonly Settings $settings,
        private readonly TechnicianTimes $times,
        private readonly VehicleUse $vehicleUse,
        private readonly BookingTimeline $timeline,
    ) {}

    /**
     * @param  int  $technicianId  The user's id
     * @param  int|null  $vehicleId  Null for the usual one of the technician
     *
     * @throws ValidationException keyed `booking`, `technician_id` or `vehicle_id`
     */
    public function handle(?User $actor, Booking $booking, int $technicianId, ?int $vehicleId): Booking
    {
        return DB::transaction(function () use ($actor, $booking, $technicianId, $vehicleId): Booking {
            $seenTechnicianId = $booking->technician_id;
            // In the order of every move, so two of them cannot wait for each other.
            Technician::query()->whereIn('user_id', array_unique([$technicianId, $seenTechnicianId]))->orderBy('user_id')->lockForUpdate()->get();
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $booking->assertScheduled();

            if ($booking->technician_id !== $seenTechnicianId) {
                throw ValidationException::withMessages(['booking' => __('Somebody else moved this job meanwhile. Load the page again.')]);
            }

            $isGivenAway = $technicianId !== $seenTechnicianId;

            if ($isGivenAway) {
                $this->assertFree($booking, $technicianId);
            }

            if ($vehicleId !== null && ($isGivenAway || $vehicleId !== $booking->vehicle_id)) {
                $this->assertVehicleFree($booking, $technicianId, $vehicleId);
            }

            $before = $booking->technician->name;
            $booking->fill([
                'technician_id' => $technicianId,
                'vehicle_id' => $vehicleId,
                'reschedule_count' => $booking->reschedule_count + ($isGivenAway ? 1 : 0),
                // Whoever has the job now sets off again.
                ...($isGivenAway ? ['on_the_way_at' => null, 'arrives_at' => null] : []),
            ])->save();

            if ($isGivenAway) {
                $this->timeline->givenTo($booking->unsetRelation('technician'), $before, $actor);
                DB::afterCommit(fn () => BookingRescheduled::dispatch($booking->id, $booking->starts_at, $seenTechnicianId, $booking->reschedule_count, false, $actor?->id));
            }

            return $booking;
        }, attempts: 3);
    }

    private function assertFree(Booking $booking, int $technicianId): void
    {
        if (! Technician::query()->bookable()->where('user_id', $technicianId)->exists()) {
            throw ValidationException::withMessages(['technician_id' => __('This technician cannot be booked. Choose another one.')]);
        }

        $others = $this->times->bookings([$technicianId], $booking->starts_at, $booking->ends_at, $booking->id)->lockForUpdate()->get(['id', 'starts_at', 'ends_at']);
        $capacity = $this->settings->get(BookingWindowsSettings::class)->capacity_per_technician;

        // The most jobs at one time are reached where one of them starts.
        foreach ([$booking->starts_at, ...$others->pluck('starts_at')] as $moment) {
            $moment = $moment->max($booking->starts_at);
            $atOnce = $others->filter(fn (Booking $other): bool => $other->starts_at->lessThanOrEqualTo($moment) && $other->ends_at->greaterThan($moment))->count();

            if ($atOnce >= $capacity) {
                throw ValidationException::withMessages(['technician_id' => __('This technician has another job at that time.')]);
            }
        }

        if ($this->times->blocks([$technicianId], $booking->starts_at, $booking->ends_at)->lockForUpdate()->first(['id']) !== null) {
            throw ValidationException::withMessages(['technician_id' => __('This technician is away at that time.')]);
        }
    }

    private function assertVehicleFree(Booking $booking, int $technicianId, int $vehicleId): void
    {
        $vehicle = Vehicle::query()->where('is_active', true)->lockForUpdate()->find($vehicleId);

        if ($vehicle === null) {
            throw ValidationException::withMessages(['vehicle_id' => __('Choose a vehicle that is in use.')]);
        }

        $taken = $this->vehicleUse->by($vehicleId, $booking->starts_at, $booking->ends_at, $technicianId, $booking->id);

        if ($taken !== null) {
            throw ValidationException::withMessages(['vehicle_id' => __(':vehicle is with :name at that time.', ['vehicle' => $vehicle->name, 'name' => $taken])]);
        }
    }
}
