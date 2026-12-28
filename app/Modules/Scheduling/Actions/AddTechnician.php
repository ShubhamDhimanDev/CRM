<?php

namespace App\Modules\Scheduling\Actions;

use App\Models\User;
use App\Modules\Scheduling\Models\Technician;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Makes a user bookable (DES-0010 B1), last in the order. The caller
 * authorises `scheduling.technician.update`.
 */
class AddTechnician
{
    /**
     * @param  string|null  $colour  `#RRGGBB`
     *
     * @throws ValidationException keyed `user_id`
     */
    public function handle(int $userId, ?string $colour, ?int $vehicleId = null): Technician
    {
        return DB::transaction(function () use ($userId, $colour, $vehicleId): Technician {
            $user = User::query()->whereNull('deactivated_at')->find($userId);

            if ($user === null) {
                throw ValidationException::withMessages(['user_id' => __('Choose an active user.')]);
            }

            $technician = Technician::query()->createOrFirst(
                ['user_id' => $user->id],
                ['colour' => $colour, 'position' => (int) Technician::query()->max('position') + 1, 'is_active' => true, 'vehicle_id' => $vehicleId],
            );

            if (! $technician->wasRecentlyCreated) {
                throw ValidationException::withMessages(['user_id' => __(':name is a technician already.', ['name' => $user->name])]);
            }

            return $technician;
        });
    }
}
