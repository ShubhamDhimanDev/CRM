<?php

namespace App\Modules\Scheduling\Actions;

use App\Modules\Scheduling\Models\Technician;
use Illuminate\Support\Facades\DB;

/**
 * Changes the colour and usual vehicle of a technician and whether they can be booked. Bookings
 * they have already stay. The caller authorises
 * `scheduling.technician.update`.
 */
class UpdateTechnician
{
    /**
     * @param  string|null  $colour  `#RRGGBB`
     */
    public function handle(Technician $technician, ?string $colour, bool $isActive, ?int $vehicleId): Technician
    {
        return DB::transaction(function () use ($technician, $colour, $isActive, $vehicleId): Technician {
            $technician = Technician::query()->lockForUpdate()->findOrFail($technician->id);
            $technician->fill(['colour' => $colour, 'is_active' => $isActive, 'vehicle_id' => $vehicleId])->save();

            return $technician;
        });
    }
}
