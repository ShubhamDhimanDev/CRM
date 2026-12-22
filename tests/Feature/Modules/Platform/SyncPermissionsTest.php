<?php

use App\Modules\Platform\Actions\SyncPermissions;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\Role;

function registerDealPermissions(): void
{
    app(PermissionRegistry::class)->register(
        new PermissionDefinition(
            name: 'testing.deal.view',
            label: 'View deals',
            description: 'See deals.',
            group: 'Deals',
            scoped: true,
            defaultScopes: ['admin' => VisibilityScope::All, 'manager' => VisibilityScope::Team, 'agent' => VisibilityScope::Own],
        ),
        new PermissionDefinition(
            name: 'testing.deal.create',
            label: 'Create deals',
            description: 'Add deals.',
            group: 'Deals',
            defaultRoles: ['manager', 'agent', 'no_such_role'],
        ),
    );
}

/**
 * @return list<string>
 */
function permissionsOfRole(string $role): array
{
    return Role::findByName($role)->permissions()->orderBy('name')->pluck('name')->all();
}

/**
 * The `testing.*` names of a permission list, in order, without the permissions other modules declare.
 *
 * @param  list<string>  $permissions
 * @return list<string>
 */
function testingPermissionsOf(array $permissions): array
{
    return array_values(array_filter($permissions, fn (string $name): bool => str_starts_with($name, 'testing.')));
}

it('creates the six default role templates', function () {
    app(SyncPermissions::class)->handle();

    $roles = Role::query()->orderBy('id')->get(['name', 'label', 'is_system'])->toArray();

    expect($roles)->toBe([
        ['name' => 'owner', 'label' => 'Owner', 'is_system' => true],
        ['name' => 'admin', 'label' => 'Admin', 'is_system' => true],
        ['name' => 'manager', 'label' => 'Manager', 'is_system' => false],
        ['name' => 'agent', 'label' => 'Agent', 'is_system' => false],
        ['name' => 'field_technician', 'label' => 'Field technician', 'is_system' => false],
        ['name' => 'accounts', 'label' => 'Accounts', 'is_system' => false],
    ]);
});

it('creates every registered permission and grants the declared defaults', function () {
    registerDealPermissions();

    $result = app(SyncPermissions::class)->handle();

    expect(Permission::query()->pluck('name')->sort()->values()->all())->toBe(collect(app(PermissionRegistry::class)->names())->sort()->values()->all())
        ->and(Permission::query()->where('name', 'testing.deal.view.team')->exists())->toBeTrue()
        ->and(testingPermissionsOf(permissionsOfRole('manager')))->toBe(['testing.deal.create', 'testing.deal.view.team'])
        ->and(testingPermissionsOf(permissionsOfRole('agent')))->toBe(['testing.deal.create', 'testing.deal.view.own'])
        ->and(permissionsOfRole('admin'))->toContain('testing.deal.view.all', 'platform.role.update', 'platform.audit.view', 'platform.commerce_settings.update')
        ->and(permissionsOfRole('accounts'))->toContain('platform.commerce_settings.update')
        ->and(testingPermissionsOf(permissionsOfRole('accounts')))->toBe([])
        ->and(permissionsOfRole('owner'))->toBe([])
        ->and($result->createdRoles)->toHaveCount(6)
        ->and(testingPermissionsOf($result->grants['agent']))->toBe(['testing.deal.view.own', 'testing.deal.create']);
});

it('records one audit entry for a run that changes something', function () {
    registerDealPermissions();

    app(SyncPermissions::class)->handle();

    $entry = AuditLog::query()->sole();
    expect($entry->event)->toBe('platform.permission.synced')
        ->and($entry->context['created_roles'])->toBe(array_column(DefaultRole::cases(), 'value'))
        ->and($entry->context['created_permissions'])->toContain('testing.deal.view.own', 'testing.deal.create')
        ->and(testingPermissionsOf($entry->context['grants']['manager']))->toBe(['testing.deal.view.team', 'testing.deal.create']);
});

it('changes nothing and records nothing when run again', function () {
    registerDealPermissions();
    app(SyncPermissions::class)->handle();
    $permissionCount = Permission::query()->count();

    $result = app(SyncPermissions::class)->handle();

    expect($result->changedAnything())->toBeFalse()
        ->and(Permission::query()->count())->toBe($permissionCount)
        ->and(Role::query()->count())->toBe(6)
        ->and(AuditLog::query()->count())->toBe(1);
});

it('never deletes permissions, roles or grants and reports orphans', function () {
    registerDealPermissions();
    app(SyncPermissions::class)->handle();
    Permission::factory()->create(['name' => 'retired.thing.view']);
    $customRole = Role::factory()->create();
    $customRole->givePermissionTo('testing.deal.create');

    $result = app(SyncPermissions::class)->handle();

    expect($result->orphans)->toBe(['retired.thing.view'])
        ->and(Permission::query()->where('name', 'retired.thing.view')->exists())->toBeTrue()
        ->and(permissionsOfRole($customRole->name))->toBe(['testing.deal.create']);
});

it('does not grant again a default an admin revoked', function () {
    registerDealPermissions();
    app(SyncPermissions::class)->handle();
    Role::findByName('agent')->revokePermissionTo('testing.deal.create');

    app(SyncPermissions::class)->handle();

    expect(testingPermissionsOf(permissionsOfRole('agent')))->toBe(['testing.deal.view.own']);
});

it('grants a permission added in an upgrade to its default roles only', function () {
    app(SyncPermissions::class)->handle();
    registerDealPermissions();

    app(SyncPermissions::class)->handle();

    expect(testingPermissionsOf(permissionsOfRole('agent')))->toBe(['testing.deal.create', 'testing.deal.view.own'])
        ->and(permissionsOfRole('accounts'))->toContain('platform.commerce_settings.update')
        ->and(testingPermissionsOf(permissionsOfRole('accounts')))->toBe([]);
});

it('recreates a missing role template with its default grants', function () {
    registerDealPermissions();
    app(SyncPermissions::class)->handle();
    Role::findByName('agent')->delete();

    $result = app(SyncPermissions::class)->handle();

    expect($result->createdRoles)->toBe(['agent'])
        ->and($result->createdPermissions)->toBe([])
        ->and(testingPermissionsOf(permissionsOfRole('agent')))->toBe(['testing.deal.create', 'testing.deal.view.own']);
});

it('keeps the label and description of an existing template', function () {
    Role::factory()->template(DefaultRole::FieldTechnician)->create(['label' => 'Fitter']);

    app(SyncPermissions::class)->handle();

    expect(Role::findByName('field_technician')->label)->toBe('Fitter');
});

it('runs from the crm:permissions:sync command and lists orphans', function () {
    Permission::factory()->create(['name' => 'retired.thing.view']);

    $this->artisan('crm:permissions:sync')
        ->expectsOutputToContain('Role templates created: 6')
        ->expectsOutputToContain('retired.thing.view')
        ->assertSuccessful();

    expect(Role::query()->count())->toBe(6);
});
