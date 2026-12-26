<?php

namespace App\Modules\Notifications\Access;

use App\Modules\Platform\Contracts\RecordTraceEraser;
use App\Modules\Platform\Data\RecordIds;
use Illuminate\Support\Facades\DB;

/**
 * Deletes the alerts staff got about erased records (DES-0013): their titles
 * name the customer.
 */
class AlertsOfErasedRecords implements RecordTraceEraser
{
    public function eraseTraces(RecordIds $records): RecordIds
    {
        foreach ($records->chunks() as [$alias, $ids]) {
            DB::table('notifications')
                ->where('data->subject_type', $alias)
                ->whereIn('data->subject_id', $ids)
                ->delete();
        }

        return new RecordIds;
    }
}
