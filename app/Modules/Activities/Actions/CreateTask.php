<?php

namespace App\Modules\Activities\Actions;

use App\Models\User;
use App\Modules\Activities\Data\TaskData;
use App\Modules\Activities\Data\TaskOrigin;
use App\Modules\Activities\Enums\TaskStatus;
use App\Modules\Activities\Events\TaskAssigned;
use App\Modules\Activities\Events\TaskCreated;
use App\Modules\Activities\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates an open task (DES-0007 "Timeline and tasks") and dispatches
 * `TaskCreated` and `TaskAssigned` after commit. An automation step gives
 * its `TaskOrigin`; when a task with that key exists, deleted ones
 * included, nothing is created and that task is returned, with
 * `wasRecentlyCreated` false (K16). The caller authorises
 * `activities.task.create` and viewing the linked record.
 */
class CreateTask
{
    public function __construct(private readonly TaskRules $rules) {}

    /**
     * @throws ValidationException keyed by field
     */
    public function handle(?User $actor, TaskData $data, ?TaskOrigin $origin = null): Task
    {
        return DB::transaction(function () use ($actor, $data, $origin): Task {
            $key = $origin === null ? [] : ['origin' => $origin->origin, 'origin_ref' => $origin->reference];
            $existing = $key === [] ? null : Task::query()->withTrashed()->where($key)->first();

            if ($existing !== null) {
                return $existing;
            }

            $attributes = [...$this->rules->attributes($data), 'status' => TaskStatus::Open, 'created_by' => $actor?->id];
            $task = $key === []
                ? Task::query()->create($attributes)
                : Task::query()->withTrashed()->createOrFirst($key, $attributes);

            if ($task->wasRecentlyCreated) {
                DB::afterCommit(function () use ($task, $actor): void {
                    TaskCreated::dispatch($task->id, $task->owner_id, $actor?->id, $task->context_type, $task->context_id);
                    TaskAssigned::dispatch($task->id, $task->owner_id, $actor?->id);
                });
            }

            return $task;
        });
    }
}
