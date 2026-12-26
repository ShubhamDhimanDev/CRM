<?php

namespace App\Modules\Activities\Jobs;

use App\Models\User;
use App\Modules\Activities\Actions\TaskSchedule;
use App\Modules\Activities\Models\Task;
use App\Modules\Activities\Queries\MyTasks;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Emails one user the tasks they have to do today (DES-0008 "Staff
 * notifications", #30): notification type `activities.daily_agenda`. Nothing
 * is sent without tasks, on a later day, or twice on one day.
 */
class SendDailyAgenda implements ShouldQueue
{
    use Queueable;

    /**
     * The notification type Activities registers.
     */
    public const string TYPE = 'activities.daily_agenda';

    /**
     * Tasks named per group, so the text fits a notification.
     */
    private const int TASKS_NAMED = 6;

    private const int TITLE_MAX = 55;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 300];

    /**
     * @param  string  $day  The local date it is about, `Y-m-d`
     */
    public function __construct(public int $userId, public string $day)
    {
        $this->onQueue(QueueName::Notifications->value);
    }

    public function handle(NotifyUsers $notifyUsers, MyTasks $myTasks, TaskSchedule $schedule, Settings $settings): void
    {
        $user = User::query()->whereNull('deactivated_at')->find($this->userId);

        if ($user === null || $schedule->local(CarbonImmutable::now())->toDateString() !== $this->day) {
            return;
        }

        $agenda = $myTasks->agenda($user, self::TASKS_NAMED);
        $total = $agenda['overdue']['total'] + $agenda['today']['total'];

        if ($total === 0) {
            return;
        }

        $regional = $settings->get(RegionalSettings::class);
        $date = $regional->date_format->phpFormat();
        $time = $regional->time_format->phpFormat();
        $parts = array_filter([
            $this->group(__('Today'), $agenda['today'], fn (Task $task): ?string => $task->due_has_time && $task->due_at !== null ? $schedule->local($task->due_at)->format($time) : null),
            $this->group(__('Overdue'), $agenda['overdue'], fn (Task $task): ?string => $task->due_at === null ? null : $schedule->local($task->due_at)->format($date)),
        ]);

        $notifyUsers->handle(
            self::TYPE,
            [$user],
            new NotificationData(
                title: $total === 1 ? __('You have 1 task for today') : __('You have :count tasks for today', ['count' => $total]),
                body: implode("\n\n", $parts),
                url: route('activities.tasks.index', absolute: false),
                actionLabel: __('Open my tasks'),
            ),
            "user:{$user->id}:{$this->day}",
        );
    }

    /**
     * @param  array{total: int, tasks: Collection<int, Task>}  $group
     * @param  callable(Task): ?string  $when
     */
    private function group(string $heading, array $group, callable $when): ?string
    {
        if ($group['total'] === 0) {
            return null;
        }

        $lines = ["{$heading} ({$group['total']})"];

        foreach ($group['tasks'] as $task) {
            $moment = $when($task);
            $lines[] = '- '.Str::limit($task->title, self::TITLE_MAX).($moment === null ? '' : " ({$moment})");
        }

        $left = $group['total'] - $group['tasks']->count();

        if ($left > 0) {
            $lines[] = __('and :count more', ['count' => $left]);
        }

        return implode("\n", $lines);
    }
}
