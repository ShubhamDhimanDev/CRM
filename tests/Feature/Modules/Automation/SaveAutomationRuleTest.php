<?php

use App\Models\User;
use App\Modules\Automation\Actions\SaveAutomationRule;
use App\Modules\Automation\Data\RuleData;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Platform\Enums\ActorType;
use App\Modules\Platform\Models\AuditLog;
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
    'timed step' => [['steps' => [['key' => 'record', 'action' => 'ledger.record_entry', 'offset' => ['value' => 3, 'unit' => 'days']]]], 'steps.0.offset'],
]);

test('switching a rule off cancels its pending steps', function () {
    AutomationFixtures::register(new TestAction);
    $rule = app(SaveAutomationRule::class)->handle(null, ledgerRuleData());
    $pending = ScheduledAction::factory()->forRule($rule, 'record')->create();
    $queued = ScheduledAction::factory()->forRule($rule, 'record')->queued()->create();

    app(SaveAutomationRule::class)->handle(null, ledgerRuleData(['isActive' => false]));

    expect($pending->refresh()->status)->toBe(ScheduledActionStatus::Cancelled)
        ->and($queued->refresh()->status)->toBe(ScheduledActionStatus::Queued);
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
