<?php

namespace App\Modules\Scheduling\Actions;

use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\Models\Vehicle;
use Illuminate\Support\Facades\DB;

/**
 * Adds or changes a vehicle. One taken out of use is no longer the usual one
 * of a technician and leaves the jobs still to be done. The caller authorises
 * `scheduling.technician.update`.
 */
class SaveVehicle
{
    public function handle(?Vehicle $vehicle, string $name, ?string $registration, bool $isActive): Vehicle
    {
        return DB::transaction(function () use ($vehicle, $name, $registration, $isActive): Vehicle {
            // Technicians come first, as in every action that locks them.
            $technicians = $vehicle === null || $isActive ? [] : Technician::query()->where('vehicle_id', $vehicle->id)->orderBy('user_id')->lockForUpdate()->get();
            $vehicle = $vehicle === null ? new Vehicle : Vehicle::query()->lockForUpdate()->findOrFail($vehicle->id);
            $vehicle->fill(['name' => $name, 'registration' => $registration, 'is_active' => $isActive])->save();

            if (! $isActive) {
                foreach ($technicians as $technician) {
                    $technician->fill(['vehicle_id' => null])->save();
                }

                Booking::query()->where('vehicle_id', $vehicle->id)->where('status', BookingStatus::Scheduled)->toBase()->update(['vehicle_id' => null, 'updated_at' => now()]);
            }

            return $vehicle;
        });
    }
}
