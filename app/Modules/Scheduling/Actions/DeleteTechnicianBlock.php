<?php

namespace App\Modules\Scheduling\Actions;

use App\Modules\Scheduling\Models\TechnicianBlock;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a time a technician could not be booked; the audit log keeps it.
 * The caller authorises `scheduling.technician.update`.
 */
class DeleteTechnicianBlock
{
    public function handle(TechnicianBlock $block): void
    {
        DB::transaction(fn () => TechnicianBlock::query()->lockForUpdate()->find($block->id)?->delete());
    }
}
