<?php

use App\Models\User;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Data\Settings\ModuleSettings;
use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\Policies\PermissionGate;
use Tests\Feature\Modules\Platform\Fixtures\Ledger\LedgerModule;
use Tests\Feature\Modules\Platform\Fixtures\Ledger\Models\LedgerEntry;

/**
 * Stores module states the way the installer or an older release left them, without the guard.
 *
 * @param  array<string, bool>  $states
 */
function storeModuleStates(array $states): void
{
    Setting::factory()->forGroup(ModuleSettings::class, ['states' => $states])->create();
}

it('registers Platform as an enabled core module', function () {
    $modules = app(ModuleRegistry::class);

    expect($modules->has('platform'))->toBeTrue()
        ->and($modules->isCore('platform'))->toBeTrue()
        ->and($modules->enabled())->toContain('platform');
});

it('uses each module default until a state is stored', function () {
    $modules = registerFixtureModules();

    expect(array_values(array_intersect($modules->enabled(), ['platform', 'ledger', 'invoicing', 'insights', 'directory'])))->toBe(['platform', 'ledger', 'invoicing', 'directory']);
});

it('uses the stored state of optional modules', function () {
    storeModuleStates(['invoicing' => false, 'insights' => true]);

    $modules = registerFixtureModules();

    expect(array_values(array_intersect($modules->enabled(), ['platform', 'ledger', 'invoicing', 'insights', 'directory'])))->toBe(['platform', 'ledger', 'insights', 'directory']);
});

it('keeps core modules enabled whatever is stored', function () {
    storeModuleStates(['directory' => false, 'platform' => false]);

    $modules = registerFixtureModules();

    expect($modules->isEnabled('directory'))->toBeTrue()
        ->and($modules->isEnabled('platform'))->toBeTrue();
});

it('never enables a key that is not registered', function () {
    storeModuleStates(['payroll' => true]);

    expect(registerFixtureModules()->isEnabled('payroll'))->toBeFalse();
});

it('blocks disabling only for enabled modules with a hard dependency', function () {
    storeModuleStates(['insights' => true]);
    $modules = registerFixtureModules();

    expect($modules->blockersForDisable('ledger'))->toBe(['invoicing'])
        ->and($modules->blockersForDisable('ledger', ['invoicing' => false, 'insights' => true]))->toBe([])
        ->and($modules->blockersForDisable('invoicing'))->toBe([]);
});

it('blocks enabling while a hard dependency is disabled', function () {
    $modules = registerFixtureModules();

    expect($modules->blockersForEnable('invoicing', ['ledger' => false]))->toBe(['ledger'])
        ->and($modules->blockersForEnable('insights', ['ledger' => false, 'invoicing' => false]))->toBe([]);
});

it('maps a class to the module whose root namespace holds it', function (object|string $subject, ?string $module) {
    registerFixtureModules();

    expect(app(ModuleRegistry::class)->moduleOfClass($subject))->toBe($module);
})->with([
    'a model of a module' => fn () => [new LedgerEntry, 'ledger'],
    'a class name of a module' => [LedgerEntry::class, 'ledger'],
    'a Platform class' => [PermissionGate::class, 'platform'],
    'a shared-kernel model' => [User::class, null],
]);

it('refuses a module key that is already registered', function () {
    registerFixtureModules()->register(LedgerModule::class);
})->throws(InvalidArgumentException::class, 'Module [ledger] is already registered.');
