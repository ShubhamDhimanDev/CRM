<?php

namespace App\Modules\Scheduling\Actions;

use App\Modules\Scheduling\Models\Technician;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sets the order of the technicians, as the calendar shows them. The caller
 * authorises `scheduling.technician.update`.
 */
class ReorderTechnicians
{
    /**
     * @param  list<int>  $technicianIds  Every technician once, in the new order
     *
     * @throws ValidationException keyed `technicians` when the list changed meanwhile
     */
    public function handle(array $technicianIds): void
    {
        DB::transaction(function () use ($technicianIds): void {
            // In the order of a booking's locks, so the two cannot wait for each other.
            $technicians = Technician::query()->orderBy('user_id')->lockForUpdate()->get()->keyBy('id');

            if ($technicians->count() !== count($technicianIds) || $technicians->except($technicianIds)->isNotEmpty()) {
                throw ValidationException::withMessages(['technicians' => __('The technicians changed meanwhile. Load the page again.')]);
            }

            foreach ($technicianIds as $index => $id) {
                $technicians->get($id)?->fill(['position' => $index + 1])->save();
            }
        });
    }
}
