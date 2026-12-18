<?php

use App\Modules\Platform\Actions\RefreshAuthorization;
use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Data\Settings\ModuleSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Events\ModuleDisabled;
use App\Modules\Platform\Events\ModuleEnabled;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Setting;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/**
 * Switches a module and returns the validation messages it was refused with.
 *
 * @return array<string, list<string>>
 */
function refusedSwitch(string $module, bool $enabled): array
{
    try {
        app(SetModuleEnabled::class)->handle(null, $module, $enabled);
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    throw new RuntimeException("Switching [{$module}] was not refused.");
}

/**
 * @return array<string, bool>
 */
function storedModuleStates(): array
{
    $setting = Setting::query()->where('group', ModuleSettings::group())->first();

    return $setting === null ? [] : $setting->payload['states'];
}

beforeEach(function () {
    registerFixtureModules();
});

it('switches a module off, audits the change and refreshes authorization', function () {
    Event::fake([ModuleDisabled::class, ModuleEnabled::class]);
    $admin = userWithRole(DefaultRole::Admin);

    $changed = app(SetModuleEnabled::class)->handle($admin, 'invoicing', false);

    expect($changed)->toBeTrue()
        ->and(app(ModuleRegistry::class)->isEnabled('invoicing'))->toBeFalse()
        ->and(storedModuleStates())->toBe(['invoicing' => false])
        ->and(app(RefreshAuthorization::class)->version())->toBe(1);
    expect(AuditLog::query()->sole())
        ->event->toBe('platform.setting.updated')
        ->actor_id->toBe($admin->id)
        ->subject_label->toBe('platform.modules')
        ->diff->toBe(['before' => ['states' => []], 'after' => ['states' => ['invoicing' => false]]]);
    Event::assertDispatchedOnce(ModuleDisabled::class, fn (ModuleDisabled $event): bool => $event->module === 'invoicing' && $event->actorId === $admin->id);
    Event::assertNotDispatched(ModuleEnabled::class);
});

it('switches a module on', function () {
    Event::fake([ModuleDisabled::class, ModuleEnabled::class]);

    app(SetModuleEnabled::class)->handle(null, 'insights', true);

    expect(app(ModuleRegistry::class)->isEnabled('insights'))->toBeTrue()
        ->and(storedModuleStates())->toBe(['insights' => true]);
    Event::assertDispatchedOnce(ModuleEnabled::class, fn (ModuleEnabled $event): bool => $event->module === 'insights' && $event->actorId === null);
});

it('writes nothing when the module already has the state', function () {
    Event::fake([ModuleDisabled::class, ModuleEnabled::class]);

    $changed = app(SetModuleEnabled::class)->handle(null, 'ledger', true);

    expect($changed)->toBeFalse()
        ->and(Setting::query()->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0)
        ->and(app(RefreshAuthorization::class)->version())->toBe(0);
    Event::assertNothingDispatched();
});

it('refuses to switch off a core module', function (string $module, string $label) {
    Event::fake([ModuleDisabled::class]);

    expect(refusedSwitch($module, false))->toBe([
        'module' => ["The {$label} module is part of the core and cannot be switched off."],
    ])
        ->and(app(ModuleRegistry::class)->isEnabled($module))->toBeTrue()
        ->and(AuditLog::query()->count())->toBe(0);
    Event::assertNothingDispatched();
})->with([
    'Platform' => ['platform', 'Platform'],
    'a registered core module' => ['directory', 'Directory'],
]);

it('refuses to switch off a module an enabled module depends on hard', function () {
    expect(refusedSwitch('ledger', false))->toBe([
        'module' => ['Switch off Invoicing first: they need Ledger.'],
    ])
        ->and(app(ModuleRegistry::class)->isEnabled('ledger'))->toBeTrue()
        ->and(AuditLog::query()->count())->toBe(0);
});

it('switches off a module that only guarded and event dependents still use', function () {
    app(SetModuleEnabled::class)->handle(null, 'insights', true);
    app(SetModuleEnabled::class)->handle(null, 'invoicing', false);

    app(SetModuleEnabled::class)->handle(null, 'ledger', false);

    expect(array_values(array_intersect(app(ModuleRegistry::class)->enabled(), ['platform', 'ledger', 'invoicing', 'insights', 'directory'])))->toBe(['platform', 'insights', 'directory']);
});

it('refuses to switch on a module whose hard dependency is disabled', function () {
    app(SetModuleEnabled::class)->handle(null, 'invoicing', false);
    app(SetModuleEnabled::class)->handle(null, 'ledger', false);

    expect(refusedSwitch('invoicing', true))->toBe([
        'module' => ['Switch on Ledger first: Invoicing needs them.'],
    ])
        ->and(app(ModuleRegistry::class)->isEnabled('invoicing'))->toBeFalse();
});

it('refuses a module that is not registered', function () {
    expect(refusedSwitch('payroll', true))->toBe(['module' => ['There is no "payroll" module.']])
        ->and(Setting::query()->count())->toBe(0);
});

it('applies the module rules to every writer of the settings group', function (array $states, string $field, string $message) {
    $errors = [];

    try {
        app(UpdateSettings::class)->handle(null, ModuleSettings::class, ['states' => $states]);
    } catch (ValidationException $exception) {
        $errors = $exception->errors();
    }

    expect($errors)->toBe([$field => [$message]])
        ->and(Setting::query()->count())->toBe(0);
})->with([
    'a core module switched off' => [['directory' => false], 'states.directory', 'The Directory module is part of the core and cannot be switched off.'],
    'a hard dependency switched off' => [['ledger' => false], 'states.ledger', 'Switch off Invoicing first: they need Ledger.'],
    'an unknown module' => [['payroll' => true], 'states.payroll', 'There is no "payroll" module.'],
]);
