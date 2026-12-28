<?php

use App\Models\User;
use App\Modules\Activities\Models\Task;
use App\Modules\Activities\Queries\DayTasks;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\DashboardRegistry;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
| The "Your day's tasks" section of the dashboard (`activities.day`): the
| user's open tasks that are overdue or due today, and today's schedule.
*/

beforeEach(function () {
    Setting::factory()->forGroup(RegionalSettings::class, ['timezone' => 'Australia/Sydney'])->create();
    // Noon on 4 May in Sydney.
    $this->travelTo(CarbonImmutable::parse('2026-05-04 12:00', 'Australia/Sydney'));
});

/**
 * The section's props as the dashboard sends them; null when it is not there.
 *
 * @return array<string, mixed>|null
 */
function dayTasksFor(User $user): ?array
{
    return collect(app(DashboardRegistry::class)->forUser($user))->firstWhere('key', 'activities.day')['props'] ?? null;
}

/**
 * An open task of the user, due at a moment in the install's timezone.
 */
function taskDue(User $user, string $due, bool $hasTime = true): Task
{
    return Task::factory()->ownedBy($user)->create([
        'due_at' => CarbonImmutable::parse($due, 'Australia/Sydney')->utc(),
        'due_has_time' => $hasTime,
    ]);
}

it('sends the section to the dashboard after the page has opened', function () {
    $user = userWithPermissions(['activities.task.view.own']);
    $task = taskDue($user, '2026-05-04 15:30');

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('sections')
            ->loadDeferredProps(fn (Assert $page) => $page
                ->where('sections.0.key', 'activities.day')
                ->where('sections.0.component', 'tasks/day-tasks')
                ->where('sections.0.props.tasks.0.id', $task->id)));
});

it('lists what is overdue and then what is due today, and nothing later or done', function () {
    $user = userWithPermissions(['activities.task.view.own']);
    $overdue = taskDue($user, '2026-05-02 09:00');
    $tonight = taskDue($user, '2026-05-04 23:30');
    taskDue($user, '2026-05-05 00:30');
    Task::factory()->ownedBy($user)->completed()->create(['due_at' => now()]);

    $props = dayTasksFor($user);

    expect(array_column($props['tasks'], 'id'))->toBe([$overdue->id, $tonight->id])
        ->and($props['overdueTotal'])->toBe(1)
        ->and($props['todayTotal'])->toBe(1);
});

it('puts today\'s tasks with a time in the schedule, in the timezone of the install', function () {
    $user = userWithPermissions(['activities.task.view.own']);
    $afternoon = taskDue($user, '2026-05-04 15:30');
    $passed = taskDue($user, '2026-05-04 00:30');
    taskDue($user, '2026-05-03 23:30');
    taskDue($user, '2026-05-05 08:00');
    taskDue($user, '2026-05-04 23:59', hasTime: false);

    $props = dayTasksFor($user);

    expect($props['now'])->toBe('12:00')
        ->and($props['schedule'])->toBe([
            ['id' => $passed->id, 'title' => $passed->title, 'time' => '00:30'],
            ['id' => $afternoon->id, 'title' => $afternoon->title, 'time' => '15:30'],
        ]);
});

it('sends a limited number of each kind and counts them all', function () {
    $user = userWithPermissions(['activities.task.view.own']);
    $tasks = Task::factory()->ownedBy($user)->count(DayTasks::LIMIT + 1);
    $tasks->create(['due_at' => now()->subDays(2)]);
    $tasks->create(['due_at' => now()->addHour()]);

    $props = dayTasksFor($user);

    expect($props['tasks'])->toHaveCount(2 * DayTasks::LIMIT)
        ->and($props['schedule'])->toHaveCount(DayTasks::LIMIT)
        ->and($props['overdueTotal'])->toBe(DayTasks::LIMIT + 1)
        ->and($props['todayTotal'])->toBe(DayTasks::LIMIT + 1);
});

it('holds only the user\'s own tasks, also for someone who may see all tasks', function (string $scope) {
    $user = userWithPermissions(["activities.task.view.{$scope}"]);
    $own = taskDue($user, '2026-05-04 15:30');
    taskDue(User::factory()->create(), '2026-05-04 15:00');

    $props = dayTasksFor($user);

    expect(array_column($props['tasks'], 'id'))->toBe([$own->id])
        ->and(array_column($props['schedule'], 'id'))->toBe([$own->id])
        ->and($props['todayTotal'])->toBe(1);
})->with(['own', 'all']);

it('leaves the section out for someone who may not see tasks', function () {
    $user = User::factory()->create();
    taskDue($user, '2026-05-04 15:30');

    expect(dayTasksFor($user))->toBeNull();
});

it('reads the tasks with the same number of queries however many there are', function () {
    $user = userWithPermissions(['activities.task.view.own', 'pipelines.deal.view.own']);
    $queries = function (int $tasks) use ($user): int {
        foreach (range(1, $tasks) as $unused) {
            Task::factory()->about(Deal::factory()->ownedBy($user)->create())->create([
                'owner_id' => $user->id,
                'due_at' => now()->addHour(),
            ]);
        }

        dayTasksFor($user);
        DB::flushQueryLog();
        DB::enableQueryLog();
        dayTasksFor($user);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    expect($queries(1))->toBe($queries(6));
});
