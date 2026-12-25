<?php

namespace App\Modules\Activities\Actions;

use App\Modules\Activities\Enums\TaskStatus;
use App\Modules\Activities\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels an open task: it no longer needs doing. `RecordsAudit` records
 * who did it and why.
 */
class CancelTask
{
    /** Cancelled by hand, as opposed to `deal_won` or `deal_lost`. */
    public const string MANUAL = 'manual';

    public function __construct(private readonly TaskRules $rules) {}

    /**
     * @param  string  $reason  A key of at most 50 characters
     *
     * @throws ValidationException keyed `task` when it is not open
     */
    public function handle(Task $task, string $reason = self::MANUAL): Task
    {
        return DB::transaction(function () use ($task, $reason): Task {
            $task = Task::query()->lockForUpdate()->findOrFail($task->id);
            $this->rules->ensureOpen($task);
            $task->fill(['status' => TaskStatus::Cancelled, 'cancel_reason' => $reason])->save();

            return $task;
        });
    }
}
