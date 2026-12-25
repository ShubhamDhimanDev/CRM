<?php

namespace App\Modules\Activities\Listeners;

use App\Models\User;
use App\Modules\Activities\Actions\TaskSchedule;
use App\Modules\Activities\Enums\TaskStatus;
use App\Modules\Activities\Events\TaskAssigned;
use App\Modules\Activities\Models\Task;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Tells a user that somebody else gave them a task (DES-0008 "Staff
 * notifications"): notification type `activities.task_assigned`. Tasks an
 * automation rule creates send nothing: one rule can plan several at once.
 */
class NotifyTaskAssignee implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    /**
     * The notification type Activities registers.
     */
    public const string TYPE = 'activities.task_assigned';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly TaskSchedule $schedule,
        private readonly Settings $settings,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Notifications->value;
    }

    public function shouldQueue(TaskAssigned $event): bool
    {
        return $event->assignedBy !== null && $event->assignedBy !== $event->ownerId;
    }

    public function handle(TaskAssigned $event): void
    {
        $task = Task::query()->with('owner')->find($event->taskId);
        $giver = User::query()->find($event->assignedBy);

        // It may be done, or belong to yet another user, meanwhile.
        if ($task === null || $giver === null || $task->status !== TaskStatus::Open || $task->owner_id !== $event->ownerId) {
            return;
        }

        $due = $this->due($task);

        $this->notifyUsers->handle(
            self::TYPE,
            [$task->owner],
            new NotificationData(
                title: __('New task: :task', ['task' => $task->title]),
                body: $due === null
                    ? __(':name gave it to you.', ['name' => $giver->name])
                    : __(':name gave it to you. Due :date.', ['name' => $giver->name, 'date' => $due]),
                url: route('activities.tasks.index', absolute: false),
                subject: $task,
            ),
            $this->idempotencyKey(),
        );
    }

    private function due(Task $task): ?string
    {
        if ($task->due_at === null) {
            return null;
        }

        $regional = $this->settings->get(RegionalSettings::class);
        $format = $regional->date_format->phpFormat();

        return $this->schedule->local($task->due_at)->format($task->due_has_time ? $format.' '.$regional->time_format->phpFormat() : $format);
    }

    /**
     * The same for a retry of this job, but not when the user gets the task
     * a second time.
     */
    private function idempotencyKey(): ?string
    {
        $uuid = $this->job?->uuid();

        return $uuid === null ? null : "job:{$uuid}";
    }
}
