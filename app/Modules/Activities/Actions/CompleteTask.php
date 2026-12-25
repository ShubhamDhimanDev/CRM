<?php

namespace App\Modules\Activities\Actions;

use App\Models\User;
use App\Modules\Activities\Data\Settings\TaskTypesSettings;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Activities\Enums\TaskStatus;
use App\Modules\Activities\Events\TaskCompleted;
use App\Modules\Activities\Models\Task;
use App\Modules\Platform\Contracts\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Completes an open task (DES-0007 "Timeline and tasks") and records it on
 * the timeline of the linked record and contact. Completing a call, email
 * or message task (by the type's `counts_as_contact`) counts as contact with
 * the customer. `TaskCompleted` is dispatched after commit.
 */
class CompleteTask
{
    public const string TIMELINE_TYPE = 'activities.task_completed';

    public function __construct(
        private readonly TaskRules $rules,
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly Settings $settings,
    ) {}

    /**
     * @throws ValidationException keyed `task` when it is not open
     */
    public function handle(?User $actor, Task $task): Task
    {
        return DB::transaction(function () use ($actor, $task): Task {
            $task = Task::query()->lockForUpdate()->findOrFail($task->id);
            $this->rules->ensureOpen($task);

            $task->fill([
                'status' => TaskStatus::Completed,
                'completed_at' => CarbonImmutable::now(),
                'completed_by' => $actor?->id,
            ])->save();

            $record = $task->context;

            if ($record !== null || $task->contact_id !== null) {
                $types = $this->settings->get(TaskTypesSettings::class);

                $this->recordTimelineEntry->handle(new TimelineEntry(
                    type: self::TIMELINE_TYPE,
                    subject: $task,
                    summary: __('Task completed: :title', ['title' => $task->title]),
                    context: $record,
                    contactId: $task->contact_id,
                    actor: $actor,
                    properties: ['task_type' => $task->type, 'task_type_label' => $types->label($task->type)],
                    countsAsContact: $types->countsAsContact($task->type),
                ));
            }

            DB::afterCommit(fn () => TaskCompleted::dispatch($task->id, $actor?->id, $task->context_type, $task->context_id));

            return $task;
        });
    }
}
