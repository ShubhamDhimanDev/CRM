<?php

use App\Models\User;
use App\Modules\Automation\Actions\CancelScheduledActions;
use App\Modules\Automation\Actions\ReplanScheduledActions;
use App\Modules\Automation\Enums\RunOutcome;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Events\AutomationRuleFailed;
use App\Modules\Automation\Jobs\EvaluateTrigger;
use App\Modules\Automation\Jobs\RunScheduledAction;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Data\Settings\PaymentTermsSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Data\SettingsSection;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Modules\Automation\Fixtures\AutomationFixtures;
use Tests\Feature\Modules\Automation\Fixtures\EntryPosted;
use Tests\Feature\Modules\Automation\Fixtures\TestAction;
use Tests\Feature\Modules\Automation\Fixtures\TestTrigger;
use Tests\Feature\Modules\Platform\Fixtures\Ledger\LedgerSettings;

/**
 * Stores the install timezone.
 */
function useInstallTimezone(string $timezone): void
{
    Setting::factory()->forGroup(RegionalSettings::class, ['timezone' => $timezone])->create();
}

/**
 * A rule on the test trigger with one step per given offset, keyed `step_1`, `step_2`, ...
 *
 * @param  list<array<string, mixed>>  $offsets
 */
function timedRule(array $offsets, string $trigger = 'ledger.entry_posted'): AutomationRule
{
    $steps = [];

    foreach ($offsets as $offset) {
        $steps[] = ['key' => 'step_'.(count($steps) + 1), 'action' => 'ledger.record_entry', 'params' => [], 'offset' => [...['direction' => 'after', 'anchor' => 'trigger', 'at' => null, 'business_days' => false], ...$offset]];
    }

    return AutomationRule::factory()->forTrigger($trigger)->create(['steps' => $steps]);
}

/**
 * Registers the trigger `ledger.meeting_booked`, fired by `EntryPosted`,
 * whose anchor `ledger.meeting_at` is read from the given closure.
 *
 * @param  Closure(): ?CarbonImmutable  $meetingAt
 */
function registerMeetingTrigger(TestAction $action, Closure $meetingAt): void
{
    AutomationFixtures::register($action)->addTrigger(new TestTrigger(
        key: 'ledger.meeting_booked',
        anchorTimes: ['ledger.meeting_at' => fn (): ?CarbonImmutable => $meetingAt()],
    ));
}

test('a timed step waits as pending in UTC and the sweep runs it once when due', function () {
    useInstallTimezone('Australia/Sydney');
    $action = new TestAction;
    AutomationFixtures::register($action);
    timedRule([['value' => 1, 'unit' => 'days', 'at' => '09:00']]);
    $this->travelTo(CarbonImmutable::parse('2026-10-02T23:00:00Z'));

    event(new EntryPosted(User::factory()->create()->id));

    $step = ScheduledAction::query()->sole();
    expect($step->status)->toBe(ScheduledActionStatus::Pending)
        ->and($step->due_at->toIso8601String())->toBe('2026-10-03T22:00:00+00:00')
        ->and($action->calls)->toBe([]);

    $this->travelTo(CarbonImmutable::parse('2026-10-03T21:59:00Z'));
    $this->artisan('automation:sweep')->assertSuccessful();
    expect($action->calls)->toBe([]);

    $this->travelTo(CarbonImmutable::parse('2026-10-03T22:00:30Z'));
    $this->artisan('automation:sweep')->assertSuccessful();
    $this->artisan('automation:sweep')->assertSuccessful();

    expect($action->calls)->toHaveCount(1)
        ->and($step->refresh()->status)->toBe(ScheduledActionStatus::Done);
});

test('timed steps are planned in the install timezone on both DST boundaries of both hemispheres', function (string $timezone, string $firedAt, string $dueAt) {
    useInstallTimezone($timezone);
    AutomationFixtures::register(new TestAction);
    timedRule([['value' => 1, 'unit' => 'days']]);
    $this->travelTo(CarbonImmutable::parse($firedAt));

    event(new EntryPosted(User::factory()->create()->id));

    $this->assertDatabaseHas('scheduled_actions', ['status' => 'pending', 'due_at' => $dueAt]);
})->with([
    'New York spring forward (10:00 EST -> 10:00 EDT)' => ['America/New_York', '2026-03-07T15:00:00Z', '2026-03-08 14:00:00'],
    'New York fall back (10:00 EDT -> 10:00 EST)' => ['America/New_York', '2026-10-31T14:00:00Z', '2026-11-01 15:00:00'],
    'Sydney spring forward (10:00 AEST -> 10:00 AEDT)' => ['Australia/Sydney', '2026-10-03T00:00:00Z', '2026-10-03 23:00:00'],
    'Sydney fall back (10:00 AEDT -> 10:00 AEST)' => ['Australia/Sydney', '2026-04-03T23:00:00Z', '2026-04-05 00:00:00'],
]);

test('an offset that refers to a setting takes the setting value when the step is planned', function () {
    Setting::factory()->forGroup(PaymentTermsSettings::class, ['due_days' => 2])->create();
    AutomationFixtures::register(new TestAction);
    timedRule([['value' => ['setting' => 'platform.payment_terms.due_days'], 'unit' => 'hours']]);
    $this->travelTo(CarbonImmutable::parse('2026-12-18T10:00:00Z'));

    event(new EntryPosted(User::factory()->create()->id));

    expect(ScheduledAction::query()->sole()->due_at->toIso8601String())->toBe('2026-12-18T12:00:00+00:00');
});

test('steps relative to a declared anchor are planned from its time, and a before step already past is skipped', function () {
    $action = new TestAction;
    $meetingAt = CarbonImmutable::parse('2026-12-18T13:00:00Z');
    registerMeetingTrigger($action, fn (): CarbonImmutable => $meetingAt);
    timedRule([
        ['value' => 24, 'unit' => 'hours', 'direction' => 'before', 'anchor' => 'ledger.meeting_at'],
        ['value' => 2, 'unit' => 'hours', 'direction' => 'before', 'anchor' => 'ledger.meeting_at'],
    ], 'ledger.meeting_booked');
    $this->travelTo(CarbonImmutable::parse('2026-12-18T10:00:00Z'));

    event(new EntryPosted(User::factory()->create()->id));

    $dayBefore = ScheduledAction::query()->where('step', 'step_1')->sole();
    $twoHoursBefore = ScheduledAction::query()->where('step', 'step_2')->sole();
    expect($dayBefore->status)->toBe(ScheduledActionStatus::Skipped)
        ->and($twoHoursBefore->status)->toBe(ScheduledActionStatus::Pending)
        ->and($twoHoursBefore->due_at->toIso8601String())->toBe('2026-12-18T11:00:00+00:00')
        ->and($twoHoursBefore->context['anchor'] ?? null)->toBe('ledger.meeting_at')
        ->and($twoHoursBefore->context['anchor_at'] ?? null)->toBe('2026-12-18T13:00:00.000000Z')
        ->and($action->calls)->toBe([]);
    expect(AutomationRun::query()->sole())
        ->scheduled_action_id->toBe($dayBefore->id)
        ->outcome->toBe(RunOutcome::SkippedGuard)
        ->message->toBe('The step was due at 2026-12-17T13:00:00.000000Z, before the trigger fired.');
});

test('a late evaluation skips a before step whose anchor has passed and runs an after step at once', function () {
    $action = new TestAction;
    registerMeetingTrigger($action, fn (): CarbonImmutable => CarbonImmutable::parse('2026-12-18T13:00:00Z'));
    timedRule([
        ['value' => 2, 'unit' => 'hours', 'direction' => 'before', 'anchor' => 'ledger.meeting_at'],
        ['value' => 1, 'unit' => 'hours', 'anchor' => 'ledger.meeting_at'],
    ], 'ledger.meeting_booked');
    $this->travelTo(CarbonImmutable::parse('2026-12-18T15:00:00Z'));

    $evaluation = new EvaluateTrigger('ledger.meeting_booked', new EntryPosted(User::factory()->create()->id), 'occurrence-1', CarbonImmutable::parse('2026-12-18T10:00:00Z'));
    dispatch_sync($evaluation);
    dispatch_sync($evaluation);

    expect(ScheduledAction::query()->where('step', 'step_1')->sole()->status)->toBe(ScheduledActionStatus::Skipped)
        ->and(ScheduledAction::query()->where('step', 'step_2')->sole()->status)->toBe(ScheduledActionStatus::Done)
        ->and($action->calls)->toHaveCount(1)
        ->and(AutomationRun::query()->where('outcome', RunOutcome::SkippedGuard)->sole()->message)
        ->toBe('The anchor [ledger.meeting_at] at 2026-12-18T13:00:00.000000Z had passed before the step could be planned.');
});

test('a before step is skipped once its anchor has passed, while an after step still runs', function (string $sweptAt, array $statuses) {
    registerMeetingTrigger(new TestAction, fn (): CarbonImmutable => CarbonImmutable::parse('2026-12-21T13:00:00Z'));
    timedRule([
        ['value' => 24, 'unit' => 'hours', 'direction' => 'before', 'anchor' => 'ledger.meeting_at'],
        ['value' => 2, 'unit' => 'hours', 'direction' => 'before', 'anchor' => 'ledger.meeting_at'],
        ['value' => 1, 'unit' => 'hours', 'anchor' => 'ledger.meeting_at'],
    ], 'ledger.meeting_booked');
    $this->travelTo(CarbonImmutable::parse('2026-12-18T10:00:00Z'));
    event(new EntryPosted(User::factory()->create()->id));

    $this->travelTo(CarbonImmutable::parse($sweptAt));
    $this->artisan('automation:sweep')->assertSuccessful();

    expect(ScheduledAction::query()->orderBy('step')->get()->map(fn (ScheduledAction $step): string => $step->status->value)->all())->toBe($statuses);
})->with([
    'swept late but before the meeting' => ['2026-12-21T12:59:00Z', ['done', 'done', 'pending']],
    'swept the day after the meeting' => ['2026-12-22T09:00:00Z', ['skipped', 'skipped', 'done']],
]);

test('a before step skipped because its anchor has passed says so in the run log', function () {
    AutomationFixtures::register(new TestAction);
    $this->travelTo(CarbonImmutable::parse('2026-12-22T09:00:00Z'));
    $step = ScheduledAction::factory()->forRule(timedRule([['value' => 2, 'unit' => 'hours']]))->queued()->create([
        'due_at' => '2026-12-21 11:00:00',
        'context' => ['anchor' => 'ledger.meeting_at', 'anchor_at' => '2026-12-21T13:00:00.000000Z'],
    ]);

    dispatch_sync(new RunScheduledAction($step->id));

    expect(AutomationRun::query()->sole())
        ->outcome->toBe(RunOutcome::SkippedGuard)
        ->message->toBe('The anchor [ledger.meeting_at] at 2026-12-21T13:00:00.000000Z had passed before the step could run.');
});

test('a step whose offset setting is above the limit of its unit is skipped with the reason', function () {
    AutomationFixtures::register(new TestAction);
    app(SettingsSectionRegistry::class)->add(new SettingsSection(
        key: 'ledger.posting',
        module: 'ledger',
        label: 'Posting',
        group: AdminGroup::General,
        page: 'ledger/admin/settings/posting',
        permission: 'ledger.settings.update',
        settingsClass: LedgerSettings::class,
    ));
    Setting::factory()->forGroup(LedgerSettings::class, ['lock_after_days' => 3651])->create();
    timedRule([['value' => ['setting' => 'ledger.posting.lock_after_days'], 'unit' => 'days', 'business_days' => true]]);

    event(new EntryPosted(User::factory()->create()->id));

    expect(ScheduledAction::query()->sole()->status)->toBe(ScheduledActionStatus::Skipped)
        ->and(AutomationRun::query()->sole()->message)->toBe('The offset of 3651 days is more than the limit of 3650.');
});

test('a step whose subject has no time for its anchor is skipped with the reason', function () {
    registerMeetingTrigger(new TestAction, fn (): ?CarbonImmutable => null);
    timedRule([['value' => 2, 'unit' => 'hours', 'direction' => 'before', 'anchor' => 'ledger.meeting_at']], 'ledger.meeting_booked');

    event(new EntryPosted(User::factory()->create()->id));

    expect(ScheduledAction::query()->sole()->status)->toBe(ScheduledActionStatus::Skipped)
        ->and(AutomationRun::query()->sole()->message)->toBe('The subject has no time for the anchor [ledger.meeting_at].');
});

test('a doubled sweep dispatches a due step once, on the automation queue', function () {
    AutomationFixtures::register(new TestAction);
    $step = ScheduledAction::factory()->forRule(timedRule([['value' => 1, 'unit' => 'hours']]))->create(['due_at' => now()->subMinute()]);
    Queue::fake([RunScheduledAction::class]);

    $this->artisan('automation:sweep')->assertSuccessful();
    $this->artisan('automation:sweep')->assertSuccessful();

    Queue::assertPushedTimes(RunScheduledAction::class, 1);
    Queue::assertPushedOn('automation', RunScheduledAction::class, fn (RunScheduledAction $job): bool => $job->scheduledActionId === $step->id);
});

test('a step whose job is delivered twice runs once', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    $step = ScheduledAction::factory()->forRule(timedRule([['value' => 1, 'unit' => 'hours']]))->queued()->create();

    dispatch_sync(new RunScheduledAction($step->id));
    dispatch_sync(new RunScheduledAction($step->id));

    expect($action->calls)->toHaveCount(1);
    $this->assertDatabaseCount('automation_runs', 1);
});

test('steps not yet due are left for a later sweep', function () {
    AutomationFixtures::register(new TestAction);
    ScheduledAction::factory()->forRule(timedRule([['value' => 1, 'unit' => 'hours']]))->create(['due_at' => now()->addMinute()]);
    Queue::fake([RunScheduledAction::class]);

    $this->artisan('automation:sweep')->assertSuccessful();

    Queue::assertNotPushed(RunScheduledAction::class);
});

test('cancelling a subject cancels its waiting steps and the sweep never runs them', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    $rule = timedRule([['value' => 1, 'unit' => 'hours']]);
    $subject = User::factory()->create();
    $pending = ScheduledAction::factory()->forRule($rule)->forSubject($subject)->create(['due_at' => now()->addHour()]);
    $queued = ScheduledAction::factory()->forRule($rule)->forSubject($subject)->queued(1)->create();
    $done = ScheduledAction::factory()->forRule($rule)->forSubject($subject)->create(['status' => ScheduledActionStatus::Done]);
    $otherSubject = ScheduledAction::factory()->forRule($rule)->create(['due_at' => now()->addHour()]);

    $cancelled = app(CancelScheduledActions::class)->handle($subject);
    $this->travel(2)->hours();
    $this->artisan('automation:sweep')->assertSuccessful();
    dispatch_sync(new RunScheduledAction($queued->id));

    expect($cancelled)->toBe(2)
        ->and($pending->refresh()->status)->toBe(ScheduledActionStatus::Cancelled)
        ->and($queued->refresh()->status)->toBe(ScheduledActionStatus::Cancelled)
        ->and($done->refresh()->status)->toBe(ScheduledActionStatus::Done)
        ->and($otherSubject->refresh()->status)->toBe(ScheduledActionStatus::Done)
        ->and($action->calls)->toHaveCount(1);
});

test('cancelling can be limited to one rule', function () {
    AutomationFixtures::register(new TestAction);
    $subject = User::factory()->create();
    $kept = ScheduledAction::factory()->forRule(timedRule([['value' => 1, 'unit' => 'hours']]))->forSubject($subject)->create();
    $cancelled = ScheduledAction::factory()->forRule($rule = timedRule([['value' => 2, 'unit' => 'hours']]))->forSubject($subject)->create();

    app(CancelScheduledActions::class)->handle($subject, $rule->key);

    expect($kept->refresh()->status)->toBe(ScheduledActionStatus::Pending)
        ->and($cancelled->refresh()->status)->toBe(ScheduledActionStatus::Cancelled);
});

test('re-planning after the anchor moved cancels the old reminder, plans the new one and does not repeat trigger steps', function () {
    $meetingAt = CarbonImmutable::parse('2026-12-20T13:00:00Z');
    registerMeetingTrigger(new TestAction, function () use (&$meetingAt): CarbonImmutable {
        return $meetingAt;
    });
    timedRule([
        ['value' => 2, 'unit' => 'hours', 'direction' => 'before', 'anchor' => 'ledger.meeting_at'],
        ['value' => 1, 'unit' => 'days'],
    ], 'ledger.meeting_booked');
    $this->travelTo(CarbonImmutable::parse('2026-12-18T10:00:00Z'));
    $subject = User::factory()->create();
    event(new EntryPosted($subject->id));
    $oldReminder = ScheduledAction::query()->where('step', 'step_1')->sole();

    $meetingAt = CarbonImmutable::parse('2026-12-21T15:00:00Z');
    app(ReplanScheduledActions::class)->handle($subject, 'ledger.meeting_booked');

    expect($oldReminder->refresh()->status)->toBe(ScheduledActionStatus::Cancelled)
        ->and(ScheduledAction::query()->where('step', 'step_1')->where('status', 'pending')->sole()->due_at->toIso8601String())->toBe('2026-12-21T13:00:00+00:00')
        ->and(ScheduledAction::query()->where('step', 'step_2')->count())->toBe(1);
});

test('re-planning keeps a reminder whose anchor did not change and restores one cancelled for the same time', function () {
    $meetingAt = CarbonImmutable::parse('2026-12-20T13:00:00Z');
    registerMeetingTrigger(new TestAction, fn (): CarbonImmutable => $meetingAt);
    timedRule([['value' => 2, 'unit' => 'hours', 'direction' => 'before', 'anchor' => 'ledger.meeting_at']], 'ledger.meeting_booked');
    $this->travelTo(CarbonImmutable::parse('2026-12-18T10:00:00Z'));
    $subject = User::factory()->create();
    event(new EntryPosted($subject->id));
    $reminder = ScheduledAction::query()->sole();

    app(ReplanScheduledActions::class)->handle($subject, 'ledger.meeting_booked');
    expect($reminder->refresh()->status)->toBe(ScheduledActionStatus::Pending);

    app(CancelScheduledActions::class)->handle($subject);
    app(ReplanScheduledActions::class)->handle($subject, 'ledger.meeting_booked');

    expect($reminder->refresh()->status)->toBe(ScheduledActionStatus::Pending);
    $this->assertDatabaseCount('scheduled_actions', 1);
});

test('re-planning for the same time lifts the cancellation of a step that is running', function () {
    $action = new TestAction;
    registerMeetingTrigger($action, fn (): CarbonImmutable => CarbonImmutable::parse('2026-12-20T13:00:00Z'));
    timedRule([['value' => 2, 'unit' => 'hours', 'direction' => 'before', 'anchor' => 'ledger.meeting_at']], 'ledger.meeting_booked');
    $this->travelTo(CarbonImmutable::parse('2026-12-18T10:00:00Z'));
    $subject = User::factory()->create();
    event(new EntryPosted($subject->id));
    $this->travelTo(CarbonImmutable::parse('2026-12-20T11:00:00Z'));
    $reminder = ScheduledAction::query()->sole();
    $reminder->update(['status' => ScheduledActionStatus::Running, 'attempts' => 1, 'claimed_at' => now()]);

    app(CancelScheduledActions::class)->handle($subject);
    app(ReplanScheduledActions::class)->handle($subject, 'ledger.meeting_booked');
    $this->travel(16)->minutes();
    $this->artisan('automation:sweep')->assertSuccessful();

    expect($reminder->refresh()->status)->toBe(ScheduledActionStatus::Done)
        ->and($action->calls)->toHaveCount(1);
});

test('re-planning after a step was renamed or removed leaves no reminder for the old time', function (array $newStep, array $pendingDueAt) {
    $meetingAt = CarbonImmutable::parse('2026-12-20T13:00:00Z');
    registerMeetingTrigger(new TestAction, function () use (&$meetingAt): CarbonImmutable {
        return $meetingAt;
    });
    $rule = timedRule([
        ['value' => 2, 'unit' => 'hours', 'direction' => 'before', 'anchor' => 'ledger.meeting_at'],
        ['value' => 5, 'unit' => 'days'],
    ], 'ledger.meeting_booked');
    $this->travelTo(CarbonImmutable::parse('2026-12-18T10:00:00Z'));
    $subject = User::factory()->create();
    event(new EntryPosted($subject->id));

    $rule->update(['steps' => [[...$rule->steps[0], ...$newStep]]]);
    $meetingAt = CarbonImmutable::parse('2026-12-21T15:00:00Z');
    app(ReplanScheduledActions::class)->handle($subject, 'ledger.meeting_booked');

    expect(ScheduledAction::query()->where('status', 'pending')->orderBy('due_at')->get()->map(fn (ScheduledAction $step): string => $step->due_at->toDateTimeString())->all())
        ->toBe($pendingDueAt);
})->with([
    'renamed' => [['key' => 'reminder'], ['2026-12-21 13:00:00', '2026-12-23 10:00:00']],
    'removed, with no anchored step left' => [['key' => 'follow_up', 'offset' => ['value' => 1, 'unit' => 'days', 'direction' => 'after', 'anchor' => 'trigger']], ['2026-12-23 10:00:00']],
]);

test('re-planning refuses a trigger that is not a registered event trigger', function () {
    AutomationFixtures::register(new TestAction);

    app(ReplanScheduledActions::class)->handle(User::factory()->create(), 'ledger.meeting_moved');
})->throws(InvalidArgumentException::class, 'Trigger [ledger.meeting_moved] is not a registered event trigger.');

test('a step stuck in the queue is dispatched again after 15 minutes', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    $rule = timedRule([['value' => 1, 'unit' => 'hours']]);
    $stuck = ScheduledAction::factory()->forRule($rule)->queued(1)->create(['claimed_at' => now()->subMinutes(16)]);
    $waiting = ScheduledAction::factory()->forRule($rule)->queued(1)->create(['claimed_at' => now()->subMinutes(10)]);

    $this->artisan('automation:sweep')->assertSuccessful();

    expect($action->calls)->toHaveCount(1)
        ->and($stuck->refresh()->status)->toBe(ScheduledActionStatus::Done)
        ->and($waiting->refresh()->status)->toBe(ScheduledActionStatus::Queued);
});

test('a step that stopped while running on its last attempt is marked failed and announced', function () {
    AutomationFixtures::register(new TestAction);
    $step = ScheduledAction::factory()->forRule(timedRule([['value' => 1, 'unit' => 'hours']]))
        ->create(['status' => ScheduledActionStatus::Running, 'attempts' => 3, 'claimed_at' => now()->subMinutes(20)]);
    Event::fake([AutomationRuleFailed::class]);

    $this->artisan('automation:sweep')->assertSuccessful();

    $run = AutomationRun::query()->sole();
    expect($step->refresh()->status)->toBe(ScheduledActionStatus::Failed)
        ->and($run->outcome)->toBe(RunOutcome::Failed)
        ->and($run->message)->toBe('The step stopped without finishing on attempt 3 of 3.');
    Event::assertDispatched(AutomationRuleFailed::class, fn (AutomationRuleFailed $event): bool => $event->scheduledActionId === $step->id && $event->runId === $run->id);
});
