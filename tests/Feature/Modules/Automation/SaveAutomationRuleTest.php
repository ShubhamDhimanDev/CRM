<?php

use App\Models\User;
use App\Modules\Automation\Actions\SaveAutomationRule;
use App\Modules\Automation\Data\RuleData;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Platform\Enums\ActorType;
use App\Modules\Platform\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Modules\Automation\Fixtures\AutomationFixtures;
use Tests\Feature\Modules\Automation\Fixtures\EntryPosted;
use Tests\Feature\Modules\Automation\Fixtures\TestAction;

use function Pest\Laravel\actingAs;

/**
 * A valid rule on the test trigger with one condition and one step.
 *
 * @param  array<string, mixed>  $overrides  Constructor arguments of `RuleData` to replace
 */
function ledgerRuleData(array $overrides = []): RuleData
{
    return new RuleData(...[
        'key' => 'ledger.record_new_entries',
        'name' => 'Record new entries',
        'trigger' => 'ledger.entry_posted',
        'conditions' => [['condition' => 'ledger.name_starts_with', 'params' => ['prefix' => 'Ada']]],
        'steps' => [['key' => 'record', 'action' => 'ledger.record_entry', 'params' => ['label' => 'Posted']]],
        ...$overrides,
    ]);
}

test('a rule is stored as data under its stable key, with only declared parameters, and audited', function () {
    AutomationFixtures::register(new TestAction);
    $admin = User::factory()->create();
    actingAs($admin);

    $rule = app(SaveAutomationRule::class)->handle($admin, ledgerRuleData([
        'conditions' => [['condition' => 'ledger.name_starts_with', 'params' => ['prefix' => 'Ada', 'undeclared' => 'dropped']]],
        'description' => 'Records every entry posted for Ada.',
    ]));

    expect($rule->refresh())
        ->key->toBe('ledger.record_new_entries')
        ->name->toBe('Record new entries')
        ->description->toBe('Records every entry posted for Ada.')
        ->trigger->toBe('ledger.entry_posted')
        ->conditions->toBe([['condition' => 'ledger.name_starts_with', 'params' => ['prefix' => 'Ada']]])
        ->steps->toBe([['key' => 'record', 'action' => 'ledger.record_entry', 'params' => ['label' => 'Posted']]])
        ->is_active->toBeTrue()
        ->updated_by->toBe($admin->id);
    expect(AuditLog::query()->where('event', 'automation.rule.created')->sole())
        ->subject_type->toBe('automation.rule')
        ->subject_id->toBe($rule->id)
        ->actor_type->toBe(ActorType::User)
        ->actor_id->toBe($admin->id);
});

test('saving a rule with an existing key updates that rule and audits the change', function () {
    AutomationFixtures::register(new TestAction);
    $existing = app(SaveAutomationRule::class)->handle(null, ledgerRuleData());

    $rule = app(SaveAutomationRule::class)->handle(null, ledgerRuleData(['name' => 'Record entries for Ada']));

    expect($rule->id)->toBe($existing->id);
    $this->assertDatabaseCount('automation_rules', 1);
    expect(AuditLog::query()->where('event', 'automation.rule.updated')->sole()->diff)->toBe([
        'before' => ['name' => 'Record new entries'],
        'after' => ['name' => 'Record entries for Ada'],
    ]);
});

test('saving a rule unchanged records no audit entry', function () {
    AutomationFixtures::register(new TestAction);
    app(SaveAutomationRule::class)->handle(null, ledgerRuleData());

    app(SaveAutomationRule::class)->handle(User::factory()->create(), ledgerRuleData());

    expect(AuditLog::query()->where('event', 'like', 'automation.rule.%')->pluck('event')->all())->toBe(['automation.rule.created']);
});

test('the order of the keys in conditions and steps is no change', function () {
    AutomationFixtures::register(new TestAction);
    app(SaveAutomationRule::class)->handle(null, ledgerRuleData());
    DB::table('automation_rules')->update([
        'conditions' => '[{"params": {"prefix": "Ada"}, "condition": "ledger.name_starts_with"}]',
        'steps' => '[{"params": {"label": "Posted"}, "action": "ledger.record_entry", "key": "record"}]',
    ]);

    app(SaveAutomationRule::class)->handle(User::factory()->create(), ledgerRuleData());

    expect(AuditLog::query()->where('event', 'like', 'automation.rule.%')->pluck('event')->all())->toBe(['automation.rule.created']);
});

it('refuses an invalid rule and writes nothing', function (array $overrides, string $field) {
    AutomationFixtures::register(new TestAction);

    expect(fn () => app(SaveAutomationRule::class)->handle(null, ledgerRuleData($overrides)))
        ->toThrow(fn (ValidationException $exception) => expect($exception->errors())->toHaveKey($field));
    $this->assertDatabaseCount('automation_rules', 0);
    $this->assertDatabaseCount('audit_logs', 0);
})->with([
    'key without a module' => [['key' => 'record_new_entries'], 'key'],
    'key too long' => [['key' => 'ledger.'.str_repeat('a', 60)], 'key'],
    'key of a module that is not installed' => [['key' => 'nosuchmodule.record_new_entries'], 'key'],
    'unregistered trigger' => [['trigger' => 'ledger.entry_deleted'], 'trigger'],
    'unregistered condition' => [['conditions' => [['condition' => 'ledger.is_large', 'params' => []]]], 'conditions.0.condition'],
    'invalid condition parameter' => [['conditions' => [['condition' => 'ledger.name_starts_with', 'params' => []]]], 'conditions.0.params.prefix'],
    'no steps' => [['steps' => []], 'steps'],
    'unregistered action' => [['steps' => [['key' => 'record', 'action' => 'ledger.archive_entry']]], 'steps.0.action'],
    'invalid action parameter' => [['steps' => [['key' => 'record', 'action' => 'ledger.record_entry', 'params' => ['label' => str_repeat('a', 51)]]]], 'steps.0.params.label'],
    'malformed step key' => [['steps' => [['key' => 'Record Entry', 'action' => 'ledger.record_entry']]], 'steps.0.key'],
    'duplicate step keys' => [['steps' => [['key' => 'record', 'action' => 'ledger.record_entry'], ['key' => 'record', 'action' => 'ledger.record_entry']]], 'steps.1.key'],
    'offset without a direction' => [['steps' => [timedStep(['value' => 3, 'unit' => 'days', 'direction' => null])]], 'steps.0.offset.direction'],
    'offset in an unknown unit' => [['steps' => [timedStep(['unit' => 'fortnights'])]], 'steps.0.offset.unit'],
    'negative offset' => [['steps' => [timedStep(['value' => -1])]], 'steps.0.offset.value'],
    'offset over the limit in minutes' => [['steps' => [timedStep(['value' => 100001, 'unit' => 'minutes'])]], 'steps.0.offset.value'],
    'offset over the limit in hours' => [['steps' => [timedStep(['value' => 87601, 'unit' => 'hours'])]], 'steps.0.offset.value'],
    'offset over the limit in days' => [['steps' => [timedStep(['value' => 3651])]], 'steps.0.offset.value'],
    'offset over the limit in weeks' => [['steps' => [timedStep(['value' => 521, 'unit' => 'weeks'])]], 'steps.0.offset.value'],
    'offset value as text' => [['steps' => [timedStep(['value' => '3'])]], 'steps.0.offset.value'],
    'offset from a setting that is not a whole number' => [['steps' => [timedStep(['value' => ['setting' => 'platform.regional.timezone']])]], 'steps.0.offset.value'],
    'offset from an unknown setting' => [['steps' => [timedStep(['value' => ['setting' => 'platform.payment_terms.grace_days']])]], 'steps.0.offset.value'],
    'anchor the trigger does not declare' => [['steps' => [timedStep(['anchor' => 'ledger.posted_on'])]], 'steps.0.offset.anchor'],
    'before the trigger itself' => [['steps' => [timedStep(['direction' => 'before'])]], 'steps.0.offset.direction'],
    'time of day on an hours offset' => [['steps' => [timedStep(['unit' => 'hours', 'at' => '09:00'])]], 'steps.0.offset.at'],
    'malformed time of day' => [['steps' => [timedStep(['at' => '9am'])]], 'steps.0.offset.at'],
    'business days on a weeks offset' => [['steps' => [timedStep(['unit' => 'weeks', 'business_days' => true])]], 'steps.0.offset.business_days'],
]);

/**
 * A step of the test action that runs at an offset: 3 days after the trigger unless overridden.
 *
 * @param  array<string, mixed>  $offset
 * @return array{key: string, action: string, offset: array<string, mixed>}
 */
function timedStep(array $offset = []): array
{
    return ['key' => 'record', 'action' => 'ledger.record_entry', 'offset' => [...['value' => 3, 'unit' => 'days', 'direction' => 'after'], ...$offset]];
}

test('a timed step is stored with its offset in full, from a literal value or a setting', function () {
    AutomationFixtures::register(new TestAction);

    $rule = app(SaveAutomationRule::class)->handle(null, ledgerRuleData(['steps' => [
        timedStep(['business_days' => true, 'at' => '09:00']),
        ['key' => 'later', 'action' => 'ledger.record_entry', 'offset' => ['value' => ['setting' => 'platform.payment_terms.due_days'], 'unit' => 'hours', 'direction' => 'after']],
    ]]));

    expect(array_column($rule->refresh()->steps, 'offset'))->toBe([
        ['value' => 3, 'unit' => 'days', 'direction' => 'after', 'anchor' => 'trigger', 'at' => '09:00', 'business_days' => true],
        ['value' => ['setting' => 'platform.payment_terms.due_days'], 'unit' => 'hours', 'direction' => 'after', 'anchor' => 'trigger', 'at' => null, 'business_days' => false],
    ]);
});

test('a step before the trigger itself is refused with a message saying why', function () {
    AutomationFixtures::register(new TestAction);

    expect(fn () => app(SaveAutomationRule::class)->handle(null, ledgerRuleData(['steps' => [timedStep(['direction' => 'before'])]])))
        ->toThrow(ValidationException::class, 'A step can only run before a time the trigger declares, such as the start of a booking, not before the trigger itself.');
});

test('switching a rule off cancels its waiting steps for good, also when it is switched on again', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    $rule = app(SaveAutomationRule::class)->handle(null, ledgerRuleData(['conditions' => []]));
    $pending = ScheduledAction::factory()->forRule($rule, 'record')->create();
    $waitingForRetry = ScheduledAction::factory()->forRule($rule, 'record')->queued(1)->create();

    app(SaveAutomationRule::class)->handle(null, ledgerRuleData(['conditions' => [], 'isActive' => false]));
    app(SaveAutomationRule::class)->handle(null, ledgerRuleData(['conditions' => []]));
    $this->travel(16)->minutes();
    $this->artisan('automation:sweep')->assertSuccessful();

    expect($pending->refresh()->status)->toBe(ScheduledActionStatus::Cancelled)
        ->and($waitingForRetry->refresh()->status)->toBe(ScheduledActionStatus::Cancelled)
        ->and($action->calls)->toBe([]);
});

test('a saved change applies to the next trigger', function () {
    $action = new TestAction;
    AutomationFixtures::register($action);
    app(SaveAutomationRule::class)->handle(null, ledgerRuleData(['conditions' => []]));
    $user = User::factory()->create();
    event(new EntryPosted($user->id));

    app(SaveAutomationRule::class)->handle(null, ledgerRuleData(['conditions' => [], 'isActive' => false]));
    event(new EntryPosted($user->id));

    expect($action->calls)->toHaveCount(1);
    expect(AutomationRule::query()->sole()->is_active)->toBeFalse();
});
