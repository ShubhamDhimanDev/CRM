<?php

namespace App\Modules\Activities\Actions;

use App\Modules\Activities\Enums\TaskStatus;
use App\Modules\Activities\Models\Task;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Cancels every open task of a record that is done with, such as a deal
 * that was won or lost (DES-0007 "Deal lifecycle"). Each is saved on its
 * own, so the audit log shows it.
 */
class CloseOpenTasksFor
{
    /**
     * @param  string  $reason  Such as `deal_won`; at most 50 characters
     * @return int How many tasks were cancelled
     */
    public function handle(Model $context, string $reason): int
    {
        return DB::transaction(function () use ($context, $reason): int {
            $tasks = Task::query()
                ->where('context_type', $context->getMorphClass())
                ->where('context_id', $context->getKey())
                ->where('status', TaskStatus::Open)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($tasks as $task) {
                $task->fill(['status' => TaskStatus::Cancelled, 'cancel_reason' => $reason])->save();
            }

            return $tasks->count();
        });
    }
}
