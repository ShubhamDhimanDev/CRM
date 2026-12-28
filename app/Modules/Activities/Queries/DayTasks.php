<?php

namespace App\Modules\Activities\Queries;

use App\Models\User;
use App\Modules\Activities\Actions\TaskSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a user has to do by the end of today, for the "Your day's tasks"
 * section of the dashboard: the open tasks that are overdue or due today,
 * and those of today with a time, for the schedule in the top bar.
 *
 * @phpstan-import-type TaskRow from TaskRows
 */
class DayTasks
{
    /**
     * Rows of each kind; the totals count them all.
     */
    public const int LIMIT = 12;

    public function __construct(
        private readonly MyTasks $myTasks,
        private readonly TaskRows $rows,
        private readonly TaskSchedule $schedule,
    ) {}

    /**
     * `now` is the time in the install timezone.
     *
     * @return array{now: string, overdueTotal: int, todayTotal: int, tasks: list<TaskRow>, schedule: list<array{id: int, title: string, time: string}>}
     */
    public function handle(User $user): array
    {
        $agenda = $this->myTasks->agenda($user, self::LIMIT);
        $schedule = [];

        foreach ($this->myTasks->timedToday($user, self::LIMIT) as $task) {
            if ($task->due_at !== null) {
                $schedule[] = ['id' => $task->id, 'title' => $task->title, 'time' => $this->schedule->local($task->due_at)->format('H:i')];
            }
        }

        return [
            'now' => $this->schedule->local(CarbonImmutable::now())->format('H:i'),
            'overdueTotal' => $agenda['overdue']['total'],
            'todayTotal' => $agenda['today']['total'],
            'tasks' => $this->rows->present($user, new Collection([...$agenda['overdue']['tasks'], ...$agenda['today']['tasks']])),
            'schedule' => $schedule,
        ];
    }
}
