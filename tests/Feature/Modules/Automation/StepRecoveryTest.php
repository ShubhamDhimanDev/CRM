<?php

use App\Models\User;
use App\Modules\Automation\Actions\CancelScheduledActions;
use App\Modules\Automation\Console\Commands\SweepAutomationCommand;
use App\Modules\Automation\Database\Factories\ScheduledActionFactory;
use App\Modules\Automation\Enums\RunOutcome;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Jobs\EvaluateTrigger;
use App\Modules\Automation\Jobs\RunScheduledAction;
use App\Modules\Automation\Listeners\NotifyRuleFailed;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Notifications\Notifications\StaffNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Modules\Automation\Fixtures\AutomationFixtures;
use Tests\Feature\Modules\Automation\Fixtures\EntryPosted;
use Tests\Feature\Modules\Automation\Fixtures\TestAction;
use Tests\Feature\Modules\Automation\Fixtures\TestCondition;

/*
| What happens to a step when the worker is behind or stops, when a run
| outlives its claim, when a step is cancelled while it runs, and when the
| queue refuses a job.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18T10:00:00Z'));
});

/**
 * Runs every job that is ready on the `automation` queue of the database driver.
 */
function workAutomationQueue(): void
{
    Artisan::call('queue:work', ['--queue' => 'automation', '--stop-when-empty' => true, '--memory' => 2048]);
}

/**
 * Runs the sweep at each of the given minutes from now.
 */
function sweepAfterMinutes(int ...$minutes): void
{
    $start = CarbonImmutable::now();

    foreach ($minutes as $minute) {
        test()->travelTo($start->addMinutes($minute));
        Artisan::call('automation:sweep');
    }
}

/**
 * Makes the queue refuse jobs of the class, as an unreachable queue server would.
 *
 * @param  class-string  $class
 */
function refuseJobsOf(string $class): void
{
    Queue::createPayloadUsing(function (?string $connection, ?string $queue, array $payload) use ($class): array {
        if ($payload['displayName'] === $class) {
            throw new RuntimeException('The queue server is unreachable.');
        }

        return [];
    });
}

function acceptAllJobs(): void
{
    Queue::createPayloadUsing(null);
}

/**
 * A step due now whose rule runs `ledger.record_entry`.
 */
function dueStep(): ScheduledActionFactory
{
    return ScheduledAction::factory()->forRule(AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->create());
}

/**
 * Registers the action and returns a step of a rule whose condition is the
 * closure: code that runs while the step is `running`, before the action.
 *
 * @param  Closure(int): bool  $check  Gets the number of the check, from 1
 */
function stepWithCheck(TestAction $action, Closure $check): ScheduledActionFactory
{
    $checks = 0;
    AutomationFixtures::register($action)->addCondition(new TestCondition(
        key: 'ledger.is_open',
        check: function () use ($check, &$checks): bool {
            return $check(++$checks);
        },
    ));

    return ScheduledAction::factory()->forRule(AutomationRule::factory()
        ->forTrigger('ledger.entry_posted')
        ->withConditions([['condition' => 'ledger.is_open', 'params' => []]])
        ->withSteps(['ledger.record_entry'])
        ->create());
}

test('steps waiting for a worker that is behind are not queued again', function () {
    config(['queue.default' => 'database']);
    AutomationFixtures::register(new TestAction);
    dueStep()->count(3)->create();

    sweepAfterMinutes(0, 16, 32, 47);

    $this->assertDatabaseCount('jobs', 3);
});

test('a step that waited for the worker still gets its retry delays', function () {
    config(['queue.default' => 'database']);
    $action = TestAction::failing('ledger.record_entry');
    AutomationFixtures::register($action);
    $step = dueStep()->create();
    sweepAfterMinutes(0, 16, 32, 47);

    workAutomationQueue();
    expect($action->calls)->toHaveCount(1)
        ->and($step->refresh()->status)->toBe(ScheduledActionStatus::Queued);

    $this->travel(59)->seconds();
    workAutomationQueue();
    expect($action->calls)->toHaveCount(1);

    $this->travel(2)->seconds();
    workAutomationQueue();
    expect($action->calls)->toHaveCount(2);

    $this->travel(301)->seconds();
    workAutomationQueue();
    expect($action->calls)->toHaveCount(3)
        ->and($step->refresh()->status)->toBe(ScheduledActionStatus::Failed);
});

test('a step queued again after 6 hours leaves its earlier job with nothing to do', function () {
    config(['queue.default' => 'database']);
    $action = TestAction::failing('ledger.record_entry');
    AutomationFixtures::register($action);
    $step = dueStep()->create();
    sweepAfterMinutes(0, 361);
    $this->assertDatabaseCount('jobs', 2);

    workAutomationQueue();

    expect($action->calls)->toHaveCount(1)
        ->and($step->refresh()->attempts)->toBe(1)
        ->and($step->status)->toBe(ScheduledActionStatus::Queued);
});

test('recovered steps do not take the place of a step that has just become due', function () {
    AutomationFixtures::register(new TestAction);
    $lost = dueStep()->forSubject(User::factory()->create())->queued()->count(SweepAutomationCommand::BATCH_SIZE)
        ->make(['due_at' => now()->subHour(), 'claimed_at' => now()->subHour()]);
    $lost->map->getAttributes()->chunk(50)->each(fn ($rows) => ScheduledAction::query()->insert($rows->all()));
    $justDue = dueStep()->create(['due_at' => now()]);
    Queue::fake([RunScheduledAction::class]);

    $this->artisan('automation:sweep')->assertSuccessful();

    expect($justDue->refresh()->status)->toBe(ScheduledActionStatus::Queued);
    Queue::assertPushedTimes(RunScheduledAction::class, SweepAutomationCommand::BATCH_SIZE + 1);
});

test('a step whose worker stopped while running it is run again after 15 minutes', function (int $minutesAgo, ScheduledActionStatus $status, int $calls) {
    $action = new TestAction;
    AutomationFixtures::register($action);
    $step = dueStep()->create(['status' => ScheduledActionStatus::Running, 'attempts' => 1, 'claimed_at' => now()->subMinutes($minutesAgo)]);

    $this->artisan('automation:sweep')->assertSuccessful();

    expect($action->calls)->toHaveCount($calls)
        ->and($step->refresh()->status)->toBe($status);
})->with([
    'stopped 16 minutes ago' => [16, ScheduledActionStatus::Done, 1],
    'may still be running after 14 minutes' => [14, ScheduledActionStatus::Running, 0],
]);

test('the step job times out before the queue hands it to another worker', function () {
    $job = new RunScheduledAction(1);

    expect($job->timeout)->toBeGreaterThan(0)
        ->toBeLessThan(config('queue.connections.database.retry_after'));
});

test('a run that fails after its step was run again does not reopen the step', function () {
    $action = new TestAction;
    $step = stepWithCheck($action, function (int $check): bool {
        if ($check === 1) {
            sweepAfterMinutes(16);

            throw new RuntimeException('The first run ends late.');
        }

        return true;
    })->create();

    $this->artisan('automation:sweep')->assertSuccessful();
    sweepAfterMinutes(16);

    expect($step->refresh()->status)->toBe(ScheduledActionStatus::Done)
        ->and($action->calls)->toHaveCount(1)
        ->and(AutomationRun::query()->sole()->outcome)->toBe(RunOutcome::Succeeded);
});

test('a run that succeeds after its step was run again has its writes rolled back', function () {
    $action = new TestAction(effect: fn (User $subject) => User::factory()->create(['name' => 'Written by the action']));
    $step = stepWithCheck($action, function (int $check): bool {
        if ($check === 1) {
            sweepAfterMinutes(16);
        }

        return true;
    })->create();

    $this->artisan('automation:sweep')->assertSuccessful();

    expect($step->refresh()->status)->toBe(ScheduledActionStatus::Done)
        ->and(User::query()->where('name', 'Written by the action')->count())->toBe(1);
    $this->assertDatabaseCount('automation_runs', 1);
});

test('a step cancelled while it runs is not retried when that run fails', function () {
    $action = new TestAction;
    $subject = User::factory()->create();
    $cancelled = null;
    $step = stepWithCheck($action, function (int $check) use ($subject, &$cancelled): bool {
        if ($check === 1) {
            $cancelled = app(CancelScheduledActions::class)->handle($subject);

            throw new RuntimeException('The first run fails.');
        }

        return true;
    })->forSubject($subject)->queued()->create();
    $job = (new RunScheduledAction($step->id))->withFakeQueueInteractions();

    app()->call([$job, 'handle']);
    sweepAfterMinutes(16);

    $job->assertNotReleased();
    expect($cancelled)->toBe(1)
        ->and($step->refresh()->status)->toBe(ScheduledActionStatus::Cancelled)
        ->and($step->finished_at)->not->toBeNull()
        ->and($action->calls)->toBe([]);
});

test('a step cancelled while it runs is still done when that run succeeds', function () {
    $action = new TestAction;
    $subject = User::factory()->create();
    $step = stepWithCheck($action, function () use ($subject): bool {
        app(CancelScheduledActions::class)->handle($subject);

        return true;
    })->forSubject($subject)->queued()->create();

    dispatch_sync(new RunScheduledAction($step->id));

    expect($step->refresh()->status)->toBe(ScheduledActionStatus::Done)
        ->and($action->calls)->toHaveCount(1);
});

test('a cancelled step whose worker stopped is not run again', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    $subject = User::factory()->create();
    $step = dueStep()->forSubject($subject)->create(['status' => ScheduledActionStatus::Running, 'attempts' => 1, 'claimed_at' => now()]);
    app(CancelScheduledActions::class)->handle($subject);

    sweepAfterMinutes(16);

    expect($step->refresh()->status)->toBe(ScheduledActionStatus::Cancelled)
        ->and($action->calls)->toBe([]);
});

test('a step the queue refused is dispatched by the next sweep', function (array $state) {
    $action = new TestAction;
    AutomationFixtures::register($action);
    $step = dueStep()->create($state);
    refuseJobsOf(RunScheduledAction::class);

    $this->artisan('automation:sweep')->assertSuccessful();
    expect($step->refresh()->status)->toBe(ScheduledActionStatus::Pending);
    acceptAllJobs();
    sweepAfterMinutes(1);

    expect($step->refresh()->status)->toBe(ScheduledActionStatus::Done)
        ->and($action->calls)->toHaveCount(1);
})->with([
    'a due step' => [[]],
    'a stuck step' => [fn (): array => ['status' => ScheduledActionStatus::Running, 'attempts' => 1, 'claimed_at' => now()->subMinutes(20)]],
]);

test('a step the queue refused while it was planned is dispatched by the next sweep', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->create();
    $evaluation = new EvaluateTrigger('ledger.entry_posted', new EntryPosted(User::factory()->create()->id), 'occurrence-1', CarbonImmutable::now('UTC'));
    refuseJobsOf(RunScheduledAction::class);

    expect(fn () => app()->call([$evaluation, 'handle']))->toThrow(RuntimeException::class, 'The queue server is unreachable.');
    acceptAllJobs();
    sweepAfterMinutes(1);

    expect($action->calls)->toHaveCount(1);
});

test('the alert of a step that failed for good is sent once by a later sweep when the queue refused it', function (Closure $arrange) {
    $holder = userWithPermissions(['automation.rule.update']);
    AutomationFixtures::register(TestAction::failing('ledger.record_entry'));
    $step = $arrange(dueStep());
    Notification::fake();
    refuseJobsOf(NotifyRuleFailed::class);

    $this->artisan('automation:sweep')->assertSuccessful();
    rescue(fn () => dispatch_sync(new RunScheduledAction($step->id)), report: false);
    expect($step->refresh()->status)->toBe(ScheduledActionStatus::Failed);
    Notification::assertNothingSent();
    acceptAllJobs();
    sweepAfterMinutes(1, 2, 61, 125);

    Notification::assertSentToTimes($holder, StaffNotification::class, 1);
    expect(AutomationRun::query()->sole()->outcome)->toBe(RunOutcome::Failed);
})->with([
    'the last attempt threw' => [fn (ScheduledActionFactory $step): ScheduledAction => $step->queued(2)->create()],
    'the worker stopped on the last attempt' => [fn (ScheduledActionFactory $step): ScheduledAction => $step->create(['status' => ScheduledActionStatus::Running, 'attempts' => 3, 'claimed_at' => now()->subMinutes(20)])],
]);
