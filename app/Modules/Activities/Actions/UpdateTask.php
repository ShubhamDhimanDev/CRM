<?php

namespace App\Modules\Activities\Actions;

use App\Models\User;
use App\Modules\Activities\Data\TaskData;
use App\Modules\Activities\Events\TaskAssigned;
use App\Modules\Activities\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes an open task. A new owner gets it through `TaskAssigned`,
 * dispatched after commit; `RecordsAudit` records the change. The caller
 * authorises `activities.task.update` and viewing a newly linked record.
 */
class UpdateTask
{
    public function __construct(private readonly TaskRules $rules) {}

    /**
     * @throws ValidationException keyed by field, or `task` when it is not open
     */
    public function handle(?User $actor, Task $task, TaskData $data): Task
    {
        return DB::transaction(function () use ($actor, $task, $data): Task {
            $task = Task::query()->lockForUpdate()->findOrFail($task->id);
            $this->rules->ensureOpen($task);

            $from = $task->owner_id;
            $task->fill($this->rules->attributes($data, $task))->save();

            if ($task->owner_id !== $from) {
                DB::afterCommit(fn () => TaskAssigned::dispatch($task->id, $task->owner_id, $actor?->id));
            }

            return $task;
        });
    }
}
