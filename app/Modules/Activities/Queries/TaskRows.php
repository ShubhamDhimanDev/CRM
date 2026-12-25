<?php

namespace App\Modules\Activities\Queries;

use App\Models\User;
use App\Modules\Activities\Actions\TaskSchedule;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Data\Settings\TaskTypesSettings;
use App\Modules\Activities\Models\Task;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tasks as the frontend shows them. `dueDate` and `dueTime` are in the
 * install timezone, for the form; `dueTime` is null for a task due on a day.
 * The linked record has a `url` only for users who may view it.
 *
 * @phpstan-type TaskRow array{id: int, title: string, type: string, typeLabel: string, description: string|null, status: string, dueAt: string|null, dueDate: string|null, dueTime: string|null, isOverdue: bool, owner: array{id: int, name: string}, contact: string|null, record: array{type: string, id: int, title: string|null, url: string|null}|null, canUpdate: bool, canComplete: bool, canDelete: bool}
 */
class TaskRows
{
    public function __construct(
        private readonly Settings $settings,
        private readonly TaskSchedule $schedule,
        private readonly TimelineTargetRegistry $targets,
    ) {}

    /**
     * @param  Collection<int, Task>  $tasks
     * @return list<TaskRow>
     */
    public function present(User $user, Collection $tasks): array
    {
        $tasks->load(['owner:id,name', 'contact:id,display_name,deleted_at', 'context']);
        $rows = [];

        foreach ($tasks as $task) {
            $rows[] = $this->row($user, $task);
        }

        return $rows;
    }

    /**
     * @return TaskRow
     */
    private function row(User $user, Task $task): array
    {
        $due = $task->due_at === null ? null : $this->schedule->local($task->due_at);

        return [
            'id' => $task->id,
            'title' => $task->title,
            'type' => $task->type,
            'typeLabel' => $this->settings->get(TaskTypesSettings::class)->label($task->type),
            'description' => $task->description,
            'status' => $task->status->value,
            'dueAt' => $task->due_at?->toIso8601String(),
            'dueDate' => $due?->format('Y-m-d'),
            'dueTime' => $task->due_has_time ? $due?->format('H:i') : null,
            'isOverdue' => $task->isOverdue(),
            'owner' => ['id' => $task->owner->id, 'name' => $task->owner->name],
            'contact' => $task->contact?->display_name,
            'record' => $this->record($user, $task),
            'canUpdate' => $user->can('update', $task),
            'canComplete' => $user->can('complete', $task),
            'canDelete' => $user->can('delete', $task),
        ];
    }

    /**
     * Null when the task has no record. The title is null when the record
     * was deleted; the link stays, so saving the task keeps it.
     *
     * @return array{type: string, id: int, title: string|null, url: string|null}|null
     */
    private function record(User $user, Task $task): ?array
    {
        if ($task->context_type === null || $task->context_id === null) {
            return null;
        }

        $record = $task->context;
        $target = $record === null ? null : $this->targets->forRecord($record);

        return [
            'type' => $task->context_type,
            'id' => $task->context_id,
            'title' => $record === null ? null : $target?->titleOf($record),
            'url' => $record !== null && $user->can('view', $record) ? $target?->urlOf($record) : null,
        ];
    }
}
