<?php

namespace App\Modules\Automation\Access;

use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Platform\Contracts\RecordTraceEraser;
use App\Modules\Platform\Data\RecordIds;

/**
 * Cancels the planned steps of erased records and removes what steps and log
 * say about them (DES-0013). The rows themselves are pruned as always.
 */
class StepsOfErasedRecords implements RecordTraceEraser
{
    public function eraseTraces(RecordIds $records): RecordIds
    {
        foreach ($records->chunks() as [$alias, $ids]) {
            $steps = fn () => ScheduledAction::query()->where('subject_type', $alias)->whereIn('subject_id', $ids);

            ScheduledAction::cancel($steps());
            $steps()->toBase()->update(['context' => null]);
            AutomationRun::query()->where('subject_type', $alias)->whereIn('subject_id', $ids)->toBase()->update(['message' => null]);
        }

        return new RecordIds;
    }
}
