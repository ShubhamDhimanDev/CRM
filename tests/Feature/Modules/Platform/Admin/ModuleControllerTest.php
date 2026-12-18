<?php

use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\ModuleSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    registerFixtureModules();
});

it('lists every module with its state, dependencies and why a switch is blocked', function () {
    $response = $this->actingAs(adminUser())->get(route('platform.modules.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('platform/admin/modules'));

    $modules = collect($response->inertiaProps('modules'))->keyBy('key');

    expect($modules['platform'])->toBe([
        'key' => 'platform',
        'label' => 'Platform',
        'description' => 'Settings, branding, roles and permissions, audit log and the shared registries every module uses.',
        'icon' => 'settings',
        'isCore' => true,
        'enabled' => true,
        'dependencies' => [],
        'blockedReason' => 'The Platform module is part of the core and cannot be switched off.',
    ])
        ->and($modules['ledger']['blockedReason'])->toBe('Switch off Invoicing first: they need Ledger.')
        ->and($modules['invoicing']['dependencies'])->toBe([
            ['key' => 'platform', 'label' => 'Platform', 'kind' => 'hard'],
            ['key' => 'ledger', 'label' => 'Ledger', 'kind' => 'hard'],
        ])
        ->and($modules['invoicing']['blockedReason'])->toBeNull()
        ->and($modules['insights']['enabled'])->toBeFalse()
        ->and($modules['insights']['blockedReason'])->toBeNull();
});

it('refuses users without the module permission with 403', function () {
    $user = userWithPermissions(['platform.settings.update']);

    $this->actingAs($user)->get(route('platform.modules.index'))->assertForbidden();
    $this->actingAs($user)->put(route('platform.modules.update', 'invoicing'), ['enabled' => false])->assertForbidden();

    expect(app(ModuleRegistry::class)->isEnabled('invoicing'))->toBeTrue();
});

it('switches a module off through SetModuleEnabled and flashes a toast', function () {
    $this->actingAs(adminUser())
        ->put(route('platform.modules.update', 'invoicing'), ['enabled' => false])
        ->assertRedirect(route('platform.modules.index'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Invoicing switched off.']);

    app(Settings::class)->forget();

    expect(app(Settings::class)->get(ModuleSettings::class)->states)->toBe(['invoicing' => false])
        ->and(AuditLog::query()->count())->toBe(1);
});

it('returns a refused switch as an error on the module and changes nothing', function (string $module, bool $enabled, string $message) {
    $this->actingAs(userWithRole(DefaultRole::Owner))
        ->from(route('platform.modules.index'))
        ->put(route('platform.modules.update', $module), ['enabled' => $enabled])
        ->assertRedirect(route('platform.modules.index'))
        ->assertSessionHasErrors(['module' => $message])
        ->assertInertiaFlashMissing('toast');

    expect(AuditLog::query()->count())->toBe(0);
})->with([
    'core module off' => ['directory', false, 'The Directory module is part of the core and cannot be switched off.'],
    'module another one needs' => ['ledger', false, 'Switch off Invoicing first: they need Ledger.'],
]);

it('validates the requested state', function () {
    $this->actingAs(adminUser())
        ->put(route('platform.modules.update', 'invoicing'), [])
        ->assertSessionHasErrors(['enabled' => 'The enabled field is required.']);
});

it('answers 404 for a module that is not registered', function () {
    $this->actingAs(adminUser())
        ->put(route('platform.modules.update', 'unknown'), ['enabled' => true])
        ->assertNotFound();
});
