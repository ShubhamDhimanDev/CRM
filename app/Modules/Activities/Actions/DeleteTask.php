<?php

namespace App\Modules\Activities\Actions;

use App\Modules\Activities\Models\Task;
use Illuminate\Support\Facades\DB;

/**
 * Soft-deletes a task in any state, audited by `RecordsAudit`. An
 * automation task keeps its (`origin`, `origin_ref`) key, so the step that
 * created it does not create it again (DES-0007 K16).
 */
class DeleteTask
{
    public function handle(Task $task): void
    {
        DB::transaction(function () use ($task): void {
            Task::query()->lockForUpdate()->findOrFail($task->id)->delete();
        });
    }
}
