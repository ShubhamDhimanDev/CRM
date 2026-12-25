<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Models\ServiceArea;
use Illuminate\Support\Facades\DB;

/**
 * Archives a service area or brings it back (K13: never deleted). New leads
 * are not matched to an archived one; deals keep it. Audited through
 * `RecordsAudit`. The caller authorises `leads.service_area.update`.
 */
class SetServiceAreaArchived
{
    public function handle(?User $actor, ServiceArea $area, bool $isArchived): ServiceArea
    {
        return DB::transaction(function () use ($area, $isArchived): ServiceArea {
            $area = ServiceArea::query()->lockForUpdate()->findOrFail($area->id);

            if (($area->archived_at !== null) !== $isArchived) {
                $area->archived_at = $isArchived ? now()->toImmutable() : null;
                $area->save();
            }

            return $area;
        });
    }
}
