<?php

use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Enums\DefaultRole;
use Tests\Feature\Modules\Automation\Fixtures\EntryPosted;
use Tests\Feature\Modules\Automation\Fixtures\TestAction;
use Tests\Feature\Modules\Automation\Fixtures\TestCondition;
use Tests\Feature\Modules\Automation\Fixtures\TestTrigger;

test('modules, packs and extensions register triggers, conditions and actions by key', function () {
    $registry = app(AutomationRegistry::class);
    $trigger = new TestTrigger;
    $condition = new TestCondition(key: 'ext-acme.is_vip', module: 'ext-acme');
    $action = new TestAction;

    $registry->addTrigger($trigger);
    $registry->addCondition($condition);
    $registry->addAction($action);

    expect($registry->trigger('ledger.entry_posted'))->toBe($trigger)
        ->and($registry->condition('ext-acme.is_vip'))->toBe($condition)
        ->and($registry->action('ledger.record_entry'))->toBe($action)
        ->and($registry->action('ledger.unknown'))->toBeNull()
        ->and($registry->triggersOf(EntryPosted::class))->toBe([$trigger])
        ->and($registry->triggersOf(stdClass::class))->toBe([]);
});

it('refuses an entry whose key is malformed, belongs to another module or is taken', function (Closure $register, string $message) {
    $registry = app(AutomationRegistry::class);
    $registry->addAction(new TestAction);

    expect(fn () => $register($registry))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no module part' => [fn (AutomationRegistry $registry) => $registry->addAction(new TestAction(key: 'record_entry')), 'Action key [record_entry] must be `<module-key>.<snake_case>`'],
    'not snake case' => [fn (AutomationRegistry $registry) => $registry->addCondition(new TestCondition(key: 'ledger.NameStartsWith')), 'Condition key [ledger.NameStartsWith] must be'],
    'other module' => [fn (AutomationRegistry $registry) => $registry->addAction(new TestAction(key: 'quotes.record_entry')), 'Action key [quotes.record_entry] must start with its module key [ledger].'],
    'taken' => [fn (AutomationRegistry $registry) => $registry->addAction(new TestAction), 'Action [ledger.record_entry] is already registered.'],
    'unknown event' => [fn (AutomationRegistry $registry) => $registry->addTrigger(new TestTrigger(event: 'App\\Events\\Missing')), 'Trigger [ledger.entry_posted] listens to [App\\Events\\Missing], which does not exist.'],
]);

test('automation is a core module with its own permissions and morph aliases', function () {
    $permissions = app(PermissionRegistry::class);

    expect(app(ModuleRegistry::class)->isCore('automation'))->toBeTrue()
        ->and($permissions->get('automation.rule.update')?->defaultGrants())->toBe([DefaultRole::Admin->value => 'automation.rule.update'])
        ->and($permissions->get('automation.run.view')?->defaultGrants())->toBe([
            DefaultRole::Admin->value => 'automation.run.view',
            DefaultRole::Manager->value => 'automation.run.view',
        ])
        ->and((new AutomationRule)->getMorphClass())->toBe('automation.rule')
        ->and((new ScheduledAction)->getMorphClass())->toBe('automation.scheduled_action')
        ->and((new AutomationRun)->getMorphClass())->toBe('automation.run');
});
