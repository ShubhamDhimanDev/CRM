<?php

namespace App\Modules\Activities\Queries;

use App\Models\User;
use App\Modules\Activities\Actions\TaskSchedule;
use App\Modules\Activities\Enums\TaskStatus;
use App\Modules\Activities\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The open tasks a user has to do, soonest first (DES-0007 "Timeline and
 * tasks"): overdue (due before now), today (the rest of today in the
 * install timezone), upcoming, and those without a due date.
 *
 * @phpstan-import-type TaskRow from TaskRows
 */
class MyTasks
{
    /**
     * Each group's rows; `total` counts them all.
     */
    public const int GROUP_LIMIT = 100;

    public function __construct(
        private readonly TaskRows $rows,
        private readonly TaskSchedule $schedule,
    ) {}

    /**
     * @return list<array{key: 'overdue'|'today'|'upcoming'|'undated', total: int, tasks: list<TaskRow>}>
     */
    public function groups(User $user): array
    {
        $now = CarbonImmutable::now();
        $endOfToday = $this->schedule->endOfDay($now);
        $queries = [
            'overdue' => $this->openTasksOf($user)->where('due_at', '<', $now),
            'today' => $this->openTasksOf($user)->where('due_at', '>=', $now)->where('due_at', '<=', $endOfToday),
            'upcoming' => $this->openTasksOf($user)->where('due_at', '>', $endOfToday)->where('due_at', '>=', $now),
            'undated' => $this->openTasksOf($user)->whereNull('due_at'),
        ];
        $groups = [];

        foreach ($queries as $key => $query) {
            $tasks = $query->clone()->orderBy('due_at')->orderBy('id')->limit(self::GROUP_LIMIT)->get();

            $groups[] = [
                'key' => $key,
                'total' => $tasks->count() < self::GROUP_LIMIT ? $tasks->count() : $query->count(),
                'tasks' => $this->rows->present($user, $tasks),
            ];
        }

        return $groups;
    }

    /**
     * What a user has to do by the end of today, for the daily agenda.
     *
     * @return array{overdue: array{total: int, tasks: Collection<int, Task>}, today: array{total: int, tasks: Collection<int, Task>}}
     */
    public function agenda(User $user, int $limit): array
    {
        $now = CarbonImmutable::now();

        return [
            'overdue' => $this->first($limit, $this->openTasksOf($user)->where('due_at', '<', $now)),
            'today' => $this->first($limit, $this->openTasksOf($user)->where('due_at', '>=', $now)->where('due_at', '<=', $this->schedule->endOfDay($now))),
        ];
    }

    /**
     * The first open tasks of today that have a time, soonest first, also
     * those whose time has passed.
     *
     * @return Collection<int, Task>
     */
    public function timedToday(User $user, int $limit): Collection
    {
        $now = CarbonImmutable::now();

        return $this->openTasksOf($user)
            ->where('due_has_time', true)
            ->where('due_at', '>', $this->schedule->endOfDay($this->schedule->local($now)->subDay()))
            ->where('due_at', '<=', $this->schedule->endOfDay($now))
            ->orderBy('due_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  Builder<Task>  $tasks
     * @return array{total: int, tasks: Collection<int, Task>}
     */
    private function first(int $limit, Builder $tasks): array
    {
        return [
            'total' => $tasks->count(),
            'tasks' => $tasks->clone()->orderBy('due_at')->orderBy('id')->limit($limit)->get(),
        ];
    }

    /**
     * The users with an open task that is overdue or due today.
     *
     * @return list<int>
     */
    public function ownersWithWorkToday(): array
    {
        $ownerIds = Task::query()
            ->where('status', TaskStatus::Open)
            ->where('due_at', '<=', $this->schedule->endOfDay(CarbonImmutable::now()))
            ->distinct()
            ->orderBy('owner_id')
            ->pluck('owner_id');

        return array_values($ownerIds->all());
    }

    /**
     * @return Builder<Task>
     */
    private function openTasksOf(User $user): Builder
    {
        return Task::query()
            ->visibleTo($user, Task::VIEW_PERMISSION)
            ->where('owner_id', $user->id)
            ->where('status', TaskStatus::Open);
    }
}
