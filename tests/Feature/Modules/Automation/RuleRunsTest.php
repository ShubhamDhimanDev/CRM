<?php

use App\Models\User;
use App\Modules\Automation\Enums\RunOutcome;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Events\AutomationRuleFailed;
use App\Modules\Automation\Jobs\EvaluateTrigger;
use App\Modules\Automation\Jobs\RunScheduledAction;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Automation\Models\ScheduledAction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Modules\Automation\Fixtures\AutomationFixtures;
use Tests\Feature\Modules\Automation\Fixtures\EntryPosted;
use Tests\Feature\Modules\Automation\Fixtures\TestAction;
use Tests\Feature\Modules\Automation\Fixtures\TestCondition;
use Tests\Feature\Modules\Automation\Fixtures\TestTrigger;

/**
 * A step that was planned and pushed to the queue, ready to run.
 */
function queuedStep(AutomationRule $rule, User $subject, int $attempts = 0): ScheduledAction
{
    return ScheduledAction::factory()->forRule($rule)->forSubject($subject)->queued($attempts)->create();
}

test('a matching enabled rule runs its action when the event fires and the run is logged', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    $rule = AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry' => ['label' => 'Posted']])->create();
    $user = User::factory()->create();

    event(new EntryPosted($user->id));

    $scheduledAction = ScheduledAction::query()->sole();
    expect($action->calls)->toHaveCount(1)
        ->and($action->calls[0]['subject_id'])->toBe($user->id)
        ->and($action->calls[0]['params'])->toBe(['label' => 'Posted'])
        ->and($action->calls[0]['context']->ruleKey)->toBe($rule->key)
        ->and($action->calls[0]['context']->stepKey)->toBe('step_1')
        ->and($action->calls[0]['context']->triggerKey)->toBe('ledger.entry_posted')
        ->and($action->calls[0]['context']->idempotencyKey)->toBe($scheduledAction->idempotency_key)
        ->and($action->calls[0]['context']->attempt)->toBe(1);
    expect($scheduledAction->status)->toBe(ScheduledActionStatus::Done)
        ->and($scheduledAction->idempotency_key)->toStartWith("{$rule->key}:step_1:platform.user:{$user->id}:");
    $this->assertDatabaseHas('automation_runs', [
        'rule_id' => $rule->id,
        'scheduled_action_id' => $scheduledAction->id,
        'step' => 'step_1',
        'action' => 'ledger.record_entry',
        'subject_type' => 'platform.user',
        'subject_id' => $user->id,
        'outcome' => RunOutcome::Succeeded->value,
        'message' => null,
    ]);
});

test('rules of other triggers and rules that are off or archived do not run', function () {
    $action = new TestAction;
    $registry = AutomationFixtures::register($action);
    $registry->addTrigger(new TestTrigger(key: 'ledger.entry_reversed', event: stdClass::class));
    AutomationRule::factory()->forTrigger('ledger.entry_reversed')->withSteps(['ledger.record_entry'])->create();
    AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->inactive()->create();
    AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->archived()->create();

    event(new EntryPosted(User::factory()->create()->id));

    expect($action->calls)->toBe([]);
    $this->assertDatabaseCount('scheduled_actions', 0);
    $this->assertDatabaseCount('automation_runs', 0);
});

test('every step of a rule runs', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    AutomationRule::factory()->forTrigger('ledger.entry_posted')
        ->state(['steps' => [
            ['key' => 'first', 'action' => 'ledger.record_entry', 'params' => ['label' => 'First']],
            ['key' => 'second', 'action' => 'ledger.record_entry', 'params' => ['label' => 'Second']],
        ]])
        ->create();

    event(new EntryPosted(User::factory()->create()->id));

    expect(array_column($action->calls, 'params'))->toBe([['label' => 'First'], ['label' => 'Second']]);
    expect(AutomationRun::query()->pluck('step')->all())->toBe(['first', 'second']);
});

test('the trigger is evaluated and its steps run on the automation queue', function () {
    AutomationFixtures::register(new TestAction);
    AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->create();
    $user = User::factory()->create();
    Queue::fake([EvaluateTrigger::class, RunScheduledAction::class]);

    event(new EntryPosted($user->id));

    Queue::assertPushedOn('automation', EvaluateTrigger::class, fn (EvaluateTrigger $job): bool => $job->triggerKey === 'ledger.entry_posted'
        && $job->event instanceof EntryPosted
        && $job->event->userId === $user->id);
    Queue::assertNotPushed(RunScheduledAction::class);
});

test('a planned step is pushed to the automation queue', function () {
    AutomationFixtures::register(new TestAction);
    AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->create();
    $job = new EvaluateTrigger('ledger.entry_posted', new EntryPosted(User::factory()->create()->id), 'occurrence-1', CarbonImmutable::now('UTC'));
    Queue::fake([RunScheduledAction::class]);

    dispatch_sync($job);

    $scheduledAction = ScheduledAction::query()->sole();
    expect($scheduledAction->status)->toBe(ScheduledActionStatus::Queued);
    Queue::assertPushedOn('automation', RunScheduledAction::class, fn (RunScheduledAction $run): bool => $run->scheduledActionId === $scheduledAction->id);
});

test('a retried evaluation of the same trigger occurrence runs nothing twice', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->create();
    $job = new EvaluateTrigger('ledger.entry_posted', new EntryPosted(User::factory()->create()->id), 'occurrence-1', CarbonImmutable::now('UTC'));

    dispatch_sync($job);
    dispatch_sync($job);

    expect($action->calls)->toHaveCount(1);
    $this->assertDatabaseCount('scheduled_actions', 1);
    $this->assertDatabaseCount('automation_runs', 1);
});

test('each new occurrence of the trigger runs the rule again', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->create();
    $user = User::factory()->create();

    event(new EntryPosted($user->id));
    event(new EntryPosted($user->id));

    expect($action->calls)->toHaveCount(2);
    $this->assertDatabaseCount('automation_runs', 2);
});

test('a step that was already claimed is not run again', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    $rule = AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->create();
    $scheduledAction = queuedStep($rule, User::factory()->create());

    dispatch_sync(new RunScheduledAction($scheduledAction->id));
    dispatch_sync(new RunScheduledAction($scheduledAction->id));

    expect($action->calls)->toHaveCount(1);
    $this->assertDatabaseCount('automation_runs', 1);
});

test('a rule whose condition fails when the event fires plans nothing', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    AutomationRule::factory()->forTrigger('ledger.entry_posted')
        ->withConditions([['condition' => 'ledger.name_starts_with', 'params' => ['prefix' => 'Ada']]])
        ->withSteps(['ledger.record_entry'])
        ->create();
    $matching = User::factory()->create(['name' => 'Ada Lovelace']);
    $other = User::factory()->create(['name' => 'Grace Hopper']);

    event(new EntryPosted($matching->id));
    event(new EntryPosted($other->id));

    expect(array_column($action->calls, 'subject_id'))->toBe([$matching->id]);
    $this->assertDatabaseCount('scheduled_actions', 1);
});

test('a step is skipped when a condition no longer passes when it runs', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    $rule = AutomationRule::factory()->forTrigger('ledger.entry_posted')
        ->withConditions([['condition' => 'ledger.name_starts_with', 'params' => ['prefix' => 'Ada']]])
        ->withSteps(['ledger.record_entry'])
        ->create();
    $scheduledAction = queuedStep($rule, User::factory()->create(['name' => 'Grace Hopper']));

    dispatch_sync(new RunScheduledAction($scheduledAction->id));

    expect($action->calls)->toBe([]);
    expect($scheduledAction->refresh()->status)->toBe(ScheduledActionStatus::Skipped);
    expect(AutomationRun::query()->sole())
        ->outcome->toBe(RunOutcome::SkippedCondition)
        ->message->toBe('Condition [ledger.name_starts_with] did not pass.');
});

test('a step is skipped when the action guard refuses or the subject is gone', function (Closure $arrange, string $message) {
    $action = new TestAction;
    AutomationFixtures::register($action);
    $rule = AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->create();
    $user = User::factory()->create();
    $scheduledAction = queuedStep($rule, $user);
    $arrange($action, $user);

    dispatch_sync(new RunScheduledAction($scheduledAction->id));

    expect($action->calls)->toBe([]);
    expect($scheduledAction->refresh()->status)->toBe(ScheduledActionStatus::Skipped);
    expect(AutomationRun::query()->sole())
        ->outcome->toBe(RunOutcome::SkippedGuard)
        ->message->toBe(str_replace(':id', (string) $user->id, $message));
})->with([
    'guard refuses' => [fn (TestAction $action, User $user) => $action->allows = false, 'The guard of action [ledger.record_entry] refused.'],
    'subject deleted' => [fn (TestAction $action, User $user) => $user->delete(), 'The subject [platform.user::id] no longer exists.'],
]);

test('a step of a rule switched off after planning is skipped', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    $rule = AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->create();
    $scheduledAction = queuedStep($rule, User::factory()->create());
    $rule->update(['is_active' => false]);

    dispatch_sync(new RunScheduledAction($scheduledAction->id));

    expect($action->calls)->toBe([]);
    expect(AutomationRun::query()->sole()->outcome)->toBe(RunOutcome::SkippedRuleInactive);
});

test('a failing action is logged and rolled back without stopping the other rules', function () {
    $succeeding = new TestAction;
    $failing = TestAction::failing(before: fn (User $subject) => $subject->update(['name' => 'Changed by the failing action']));
    AutomationFixtures::register($succeeding, $failing);
    $failingRule = AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.post_to_bank'])->create();
    $succeedingRule = AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->create();
    $user = User::factory()->create(['name' => 'Ada Lovelace']);

    event(new EntryPosted($user->id));

    expect($succeeding->calls)->toHaveCount(1);
    expect($user->refresh()->name)->toBe('Ada Lovelace');
    expect(AutomationRun::query()->where('rule_id', $failingRule->id)->sole())
        ->outcome->toBe(RunOutcome::Failed)
        ->message->toBe('RuntimeException: The bank did not answer.');
    expect(AutomationRun::query()->where('rule_id', $succeedingRule->id)->sole()->outcome)->toBe(RunOutcome::Succeeded);
    expect(ScheduledAction::query()->where('rule_id', $failingRule->id)->sole())
        ->status->toBe(ScheduledActionStatus::Queued)
        ->attempts->toBe(1)
        ->finished_at->toBeNull();
});

test('a step that fails on its last attempt is marked failed and announced', function () {
    AutomationFixtures::register(TestAction::failing());
    $rule = AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.post_to_bank'])->create();
    $scheduledAction = queuedStep($rule, User::factory()->create(), attempts: RunScheduledAction::MAX_ATTEMPTS - 1);
    Event::fake([AutomationRuleFailed::class]);

    dispatch_sync(new RunScheduledAction($scheduledAction->id));

    $run = AutomationRun::query()->sole();
    expect($run->outcome)->toBe(RunOutcome::Failed);
    expect($scheduledAction->refresh())
        ->status->toBe(ScheduledActionStatus::Failed)
        ->attempts->toBe(RunScheduledAction::MAX_ATTEMPTS)
        ->finished_at->not->toBeNull();
    Event::assertDispatched(AutomationRuleFailed::class, fn (AutomationRuleFailed $event): bool => $event->ruleId === $rule->id
        && $event->scheduledActionId === $scheduledAction->id
        && $event->runId === $run->id);
});

test('a failed attempt that can be retried is not announced', function () {
    AutomationFixtures::register(TestAction::failing());
    $rule = AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.post_to_bank'])->create();
    $scheduledAction = queuedStep($rule, User::factory()->create());
    Event::fake([AutomationRuleFailed::class]);

    dispatch_sync(new RunScheduledAction($scheduledAction->id));

    Event::assertNotDispatched(AutomationRuleFailed::class);
});

/**
 * Makes every insert of a step of the rule fail, as a locked or unreachable
 * database would, until the returned closure is called.
 *
 * @return Closure(): void
 */
function failPlanningOf(AutomationRule $rule): Closure
{
    $failing = true;

    DB::connection()->beforeExecuting(function (string $query, array $bindings, Connection $connection) use (&$failing, $rule): void {
        if (! $failing || preg_match('/^insert .*into .scheduled_actions. \((.+?)\)/', $query, $match) !== 1) {
            return;
        }

        $columns = array_map(fn (string $column): string => trim($column, ' `"'), explode(',', $match[1]));

        if ($bindings[array_search('rule_id', $columns, true)] === $rule->id) {
            throw new QueryException($connection->getName(), $query, $bindings, new PDOException('database is locked'));
        }
    });

    return function () use (&$failing): void {
        $failing = false;
    };
}

test('a planning error fails the evaluation once the other rules are planned', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    $broken = AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->create();
    $healthy = AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->create();
    failPlanningOf($broken);
    $job = new EvaluateTrigger('ledger.entry_posted', new EntryPosted(User::factory()->create()->id), 'occurrence-1', CarbonImmutable::now('UTC'));

    expect(fn () => app()->call([$job, 'handle']))->toThrow(QueryException::class, 'database is locked');

    expect(ScheduledAction::query()->pluck('rule_id')->all())->toBe([$healthy->id])
        ->and($action->calls)->toHaveCount(1);
});

test('a retried evaluation plans the steps a planning error left out, and nothing twice', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    $broken = AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->create();
    $healthy = AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.record_entry'])->create();
    $recover = failPlanningOf($broken);
    $job = new EvaluateTrigger('ledger.entry_posted', new EntryPosted(User::factory()->create()->id), 'occurrence-1', CarbonImmutable::now('UTC'));
    rescue(fn () => app()->call([$job, 'handle']), report: false);
    $recover();

    app()->call([$job, 'handle']);

    expect(ScheduledAction::query()->orderBy('rule_id')->pluck('rule_id')->all())->toBe([$broken->id, $healthy->id])
        ->and($action->calls)->toHaveCount(2);
    $this->assertDatabaseCount('automation_runs', 2);
});

test('a failed attempt is retried after one minute, then after five minutes', function (int $previousAttempts, int $delay) {
    AutomationFixtures::register(TestAction::failing());
    $rule = AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.post_to_bank'])->create();
    $scheduledAction = queuedStep($rule, User::factory()->create(), attempts: $previousAttempts);
    $job = (new RunScheduledAction($scheduledAction->id))->withFakeQueueInteractions();

    app()->call([$job, 'handle']);

    $job->assertReleased(delay: $delay);
})->with([
    'after the first attempt' => [0, 60],
    'after the second attempt' => [1, 300],
]);

test('a step is not released again after its last attempt', function () {
    AutomationFixtures::register(TestAction::failing());
    $rule = AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.post_to_bank'])->create();
    $scheduledAction = queuedStep($rule, User::factory()->create(), attempts: RunScheduledAction::MAX_ATTEMPTS - 1);
    $job = (new RunScheduledAction($scheduledAction->id))->withFakeQueueInteractions();

    app()->call([$job, 'handle']);

    $job->assertNotReleased();
});

test('a condition that throws does not stop planning, and the step fails when it runs', function () {
    $action = new TestAction;
    $registry = AutomationFixtures::register($action);
    $registry->addCondition(TestCondition::throwing());
    AutomationRule::factory()->forTrigger('ledger.entry_posted')
        ->withConditions([['condition' => 'ledger.credit_checked', 'params' => []]])
        ->withSteps(['ledger.record_entry'])
        ->create();

    event(new EntryPosted(User::factory()->create()->id));

    expect($action->calls)->toBe([]);
    expect(ScheduledAction::query()->sole())
        ->status->toBe(ScheduledActionStatus::Queued)
        ->attempts->toBe(1);
    expect(AutomationRun::query()->sole())
        ->outcome->toBe(RunOutcome::Failed)
        ->message->toBe('RuntimeException: The credit check is unavailable.');
});

test('nothing runs while the trigger module is disabled', function () {
    AutomationFixtures::storeModuleStates(['ledger' => false, 'invoicing' => false]);
    $action = new TestAction(key: 'directory.record_entry', module: 'directory');
    AutomationFixtures::register($action);
    AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['directory.record_entry'])->create();

    event(new EntryPosted(User::factory()->create()->id));

    expect($action->calls)->toBe([]);
    $this->assertDatabaseCount('scheduled_actions', 0);
    $this->assertDatabaseCount('automation_runs', 0);
});

test('a step is skipped and logged when a module of its rule is disabled', function (string $ruleKey, ?string $conditionModule, string $actionModule, string $message) {
    AutomationFixtures::storeModuleStates(['invoicing' => false]);
    $action = new TestAction(key: "{$actionModule}.record_entry", module: $actionModule);
    $registry = AutomationFixtures::register($action);
    $conditions = [];

    if ($conditionModule !== null) {
        $registry->addCondition(new TestCondition(key: "{$conditionModule}.name_starts_with", module: $conditionModule));
        $conditions = [['condition' => "{$conditionModule}.name_starts_with", 'params' => ['prefix' => 'Ada']]];
    }

    $rule = AutomationRule::factory()->forTrigger('ledger.entry_posted')
        ->state(['key' => $ruleKey])
        ->withConditions($conditions)
        ->withSteps(["{$actionModule}.record_entry"])
        ->create();

    event(new EntryPosted(User::factory()->create(['name' => 'Ada Lovelace'])->id));

    expect($action->calls)->toBe([]);
    expect(ScheduledAction::query()->where('rule_id', $rule->id)->sole()->status)->toBe(ScheduledActionStatus::Skipped);
    expect(AutomationRun::query()->sole())
        ->outcome->toBe(RunOutcome::SkippedModuleDisabled)
        ->message->toBe($message);
})->with([
    'action module' => ['ledger.post_entries', null, 'invoicing', 'Action [invoicing.record_entry] belongs to module [invoicing], which is disabled.'],
    'condition module' => ['ledger.post_entries', 'insights', 'ledger', 'Condition [insights.name_starts_with] belongs to module [insights], which is disabled.'],
    'rule module (an extension switched off)' => ['insights.post_entries', null, 'ledger', 'Rule [insights.post_entries] belongs to module [insights], which is disabled.'],
]);

test('a step whose action is no longer registered is skipped and logged', function () {
    AutomationFixtures::register();
    $rule = AutomationRule::factory()->forTrigger('ledger.entry_posted')->withSteps(['ledger.removed_action'])->create();
    $scheduledAction = queuedStep($rule, User::factory()->create());

    dispatch_sync(new RunScheduledAction($scheduledAction->id));

    expect(AutomationRun::query()->sole())
        ->outcome->toBe(RunOutcome::SkippedModuleDisabled)
        ->message->toBe('Action [ledger.removed_action] is not registered.');
});
