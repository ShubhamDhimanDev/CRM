<?php

use App\Modules\Platform\Actions\RefreshAuthorization;
use App\Modules\Platform\Actions\SyncPermissions;
use App\Modules\Platform\Actions\UpdateRolePermissions;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Builders\AuditLogBuilder;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Declares two job permissions, with no default grants, and stores them with the role templates.
 */
function syncJobPermissions(): void
{
    app(PermissionRegistry::class)->register(
        new PermissionDefinition('testing.job.view', 'View jobs', 'See jobs.', 'Jobs', scoped: true),
        new PermissionDefinition('testing.job.create', 'Create jobs', 'Add jobs.', 'Jobs'),
    );

    app(SyncPermissions::class)->handle();
}

dataset('access-management permissions', [
    'platform.user.update' => ['platform.user.update', 'Manage users'],
    'platform.user.invite' => ['platform.user.invite', 'Invite users'],
    'platform.role.update' => ['platform.role.update', 'Manage roles'],
    'platform.team.update' => ['platform.team.update', 'Manage teams'],
]);

function permissionChangeEntries(): AuditLogBuilder
{
    return AuditLog::query()->where('event', 'platform.role.permissions_changed');
}

/**
 * @return list<string>
 */
function grantedJobPermissions(Role $role): array
{
    return $role->permissions()->where('name', 'like', 'testing.job.%')->orderBy('name')->pluck('name')->all();
}

it('grants the saved rows and records the change', function () {
    syncJobPermissions();
    $admin = adminUser();
    grantPermissions(Role::findByName('admin'), ['testing.job.view.all', 'testing.job.create']);
    $role = Role::findByName('agent');

    app(UpdateRolePermissions::class)->handle($admin, $role, [
        'testing.job.view' => VisibilityScope::Own,
        'testing.job.create' => true,
    ]);

    expect(grantedJobPermissions($role))->toBe(['testing.job.create', 'testing.job.view.own']);

    expect(permissionChangeEntries()->sole())
        ->event->toBe('platform.role.permissions_changed')
        ->actor_id->toBe($admin->id)
        ->subject_type->toBe('platform.role')
        ->subject_id->toBe($role->id)
        ->diff->toBe([
            'before' => ['testing.job.view' => null, 'testing.job.create' => false],
            'after' => ['testing.job.view' => 'own', 'testing.job.create' => true],
        ]);
});

it('keeps one scope per ability when the scope changes', function () {
    syncJobPermissions();
    $role = Role::findByName('manager');
    $role->givePermissionTo('testing.job.view.own');

    app(UpdateRolePermissions::class)->handle(null, $role, ['testing.job.view' => VisibilityScope::Team]);

    expect(grantedJobPermissions($role))->toBe(['testing.job.view.team'])
        ->and(permissionChangeEntries()->sole()->diff)->toBe([
            'before' => ['testing.job.view' => 'own'],
            'after' => ['testing.job.view' => 'team'],
        ]);
});

it('revokes rows saved as none or not granted', function () {
    syncJobPermissions();
    $role = Role::findByName('manager');
    $role->givePermissionTo(['testing.job.view.team', 'testing.job.create']);

    app(UpdateRolePermissions::class)->handle(null, $role, ['testing.job.view' => null, 'testing.job.create' => false]);

    expect(grantedJobPermissions($role))->toBe([]);
});

it('leaves rows that are not saved untouched', function () {
    syncJobPermissions();
    $role = Role::findByName('manager');
    $role->givePermissionTo('testing.job.view.all');

    app(UpdateRolePermissions::class)->handle(null, $role, ['testing.job.create' => true]);

    expect(grantedJobPermissions($role))->toBe(['testing.job.create', 'testing.job.view.all']);
});

it('records nothing when the saved rows match the grants', function () {
    syncJobPermissions();
    $role = Role::findByName('manager');
    $role->givePermissionTo('testing.job.create');

    $version = app(RefreshAuthorization::class)->version();

    app(UpdateRolePermissions::class)->handle(null, $role, ['testing.job.create' => true, 'testing.job.view' => null]);

    expect(permissionChangeEntries()->exists())->toBeFalse()
        ->and(app(RefreshAuthorization::class)->version())->toBe($version);
});

it('makes a new grant effective on the next check and bumps the authorization version', function () {
    syncJobPermissions();
    $agent = userWithRole(Role::findByName('agent'));
    expect($agent->can('testing.job.create'))->toBeFalse();
    $version = app(RefreshAuthorization::class)->version();

    app(UpdateRolePermissions::class)->handle(null, Role::findByName('agent'), ['testing.job.create' => true]);

    expect($agent->fresh()->can('testing.job.create'))->toBeTrue()
        ->and(app(RefreshAuthorization::class)->version())->toBe($version + 1);
});

it('refuses to change the Owner role', function () {
    syncJobPermissions();
    $owner = userWithRole(DefaultRole::Owner);

    expect(fn () => app(UpdateRolePermissions::class)->handle($owner, Role::findByName('owner'), ['testing.job.create' => true]))
        ->toThrow(ValidationException::class, 'The Owner role is allowed everything');

    expect(grantedJobPermissions(Role::findByName('owner')))->toBe([]);
});

it('forbids a non-Owner from changing the Admin role or a privileged custom role', function (Closure $makeRole) {
    syncJobPermissions();
    $actor = userWithPermissions(['platform.role.update', 'testing.job.create']);
    $role = $makeRole();
    $state = accessState();

    expect(fn () => app(UpdateRolePermissions::class)->handle($actor, $role, ['testing.job.create' => true]))
        ->toThrow(AuthorizationException::class, "Only an Owner may change the {$role->label} role.");

    expect(accessState())->toBe($state);
})->with([
    'the Admin role' => fn () => Role::findByName('admin'),
    'a role granting platform.user.invite' => fn () => roleWithPermissions(['platform.user.invite'], ['label' => 'Recruiter']),
]);

it('forbids a non-Owner from granting an access-management permission', function (string $permission, string $label) {
    $actor = adminUser();
    $role = roleWithPermissions([]);
    $state = accessState();

    expect(fn () => app(UpdateRolePermissions::class)->handle($actor, $role, [$permission => true]))
        ->toThrow(AuthorizationException::class, "Only an Owner may grant or remove \"{$label}\".");

    expect(accessState())->toBe($state);
})->with('access-management permissions');

it('forbids a non-Owner from removing an access-management permission', function (string $permission, string $label) {
    $actor = adminUser();
    $role = roleWithPermissions([$permission], ['label' => 'Delegate']);
    $state = accessState();

    expect(fn () => app(UpdateRolePermissions::class)->handle($actor, $role, [$permission => false]))
        ->toThrow(AuthorizationException::class, 'Only an Owner may change the Delegate role.');

    expect(accessState())->toBe($state);
})->with('access-management permissions');

it('lets an Owner grant and remove an access-management permission', function (string $permission) {
    $owner = userWithRole(DefaultRole::Owner);
    $role = roleWithPermissions([]);
    Permission::findOrCreate($permission);

    app(UpdateRolePermissions::class)->handle($owner, $role, [$permission => true]);
    expect($role->permissions()->pluck('name')->all())->toBe([$permission]);

    app(UpdateRolePermissions::class)->handle($owner, $role, [$permission => false]);
    expect($role->permissions()->pluck('name')->all())->toBe([]);
})->with('access-management permissions');

it('forbids a non-Owner from granting a permission beyond their own grants', function (array $grants, string $notAllowed) {
    registerAccessTestPermissions();
    $actor = userWithPermissions(['platform.role.update', 'testing.report.export', 'testing.deal.view.team']);
    $role = roleWithPermissions([]);
    Permission::findOrCreate('testing.invoice.void');
    Permission::findOrCreate('testing.deal.view.all');
    $state = accessState();

    expect(fn () => app(UpdateRolePermissions::class)->handle($actor, $role, $grants))
        ->toThrow(ValidationException::class, "You can only grant permissions you hold yourself, at the same or a narrower scope. Not allowed: {$notAllowed}.");

    expect(accessState())->toBe($state);
})->with([
    'a permission the actor lacks' => [['testing.report.export' => true, 'testing.invoice.void' => true], 'Void invoices'],
    'a wider scope than the actor holds' => [['testing.deal.view' => VisibilityScope::All], 'View deals (all)'],
]);

it('forbids a non-Owner from changing a role that already holds a permission they lack', function () {
    registerAccessTestPermissions();
    $actor = userWithPermissions(['platform.role.update', 'testing.report.export']);
    $role = roleWithPermissions(['testing.invoice.void']);
    $state = accessState();

    expect(fn () => app(UpdateRolePermissions::class)->handle($actor, $role, ['testing.report.export' => true]))
        ->toThrow(AuthorizationException::class, 'You can only change roles whose permissions you hold yourself.');

    expect(accessState())->toBe($state);
});

it('lets a non-Owner set a scope narrower than their own', function () {
    registerAccessTestPermissions();
    $actor = userWithPermissions(['platform.role.update', 'testing.deal.view.all']);
    $role = roleWithPermissions([]);
    Permission::findOrCreate('testing.deal.view.team');

    app(UpdateRolePermissions::class)->handle($actor, $role, ['testing.deal.view' => VisibilityScope::Team]);

    expect($role->permissions()->pluck('name')->all())->toBe(['testing.deal.view.team']);
});

it('forbids a non-Owner from changing a role they hold, even with a permission they hold', function () {
    registerAccessTestPermissions();
    $heldRole = roleWithPermissions(['platform.role.update']);
    $actor = userWithRole($heldRole);
    $actor->assignRole(roleWithPermissions(['testing.report.export']));
    $state = accessState();

    expect(fn () => app(UpdateRolePermissions::class)->handle($actor, $heldRole, ['testing.report.export' => true]))
        ->toThrow(AuthorizationException::class, 'You cannot change a role you hold.');

    expect(accessState())->toBe($state);
});

it('lets an Owner who also holds the Admin role change the Admin role', function () {
    syncJobPermissions();
    $owner = userWithRole(DefaultRole::Owner);
    $owner->assignRole('admin');

    app(UpdateRolePermissions::class)->handle($owner, Role::findByName('admin'), ['testing.job.create' => true]);

    expect(grantedJobPermissions(Role::findByName('admin')))->toBe(['testing.job.create']);
});

it('lets an Owner change the Admin role', function () {
    syncJobPermissions();

    app(UpdateRolePermissions::class)->handle(userWithRole(DefaultRole::Owner), Role::findByName('admin'), ['testing.job.create' => true]);

    expect(grantedJobPermissions(Role::findByName('admin')))->toBe(['testing.job.create']);
});

it('rejects a row that is unknown or has the wrong kind of value', function (array $grants, string $message) {
    syncJobPermissions();
    $role = Role::findByName('agent');

    expect(fn () => app(UpdateRolePermissions::class)->handle(null, $role, $grants))
        ->toThrow(ValidationException::class, $message);

    expect(grantedJobPermissions($role))->toBe([]);
})->with([
    'an undeclared permission' => [['testing.job.archive' => true], 'does not exist'],
    'a stored scoped name instead of the declared name' => [['testing.job.view.own' => true], 'does not exist'],
    'a bool for a scoped permission' => [['testing.job.view' => true], 'needs a scope'],
    'a scope for an unscoped permission' => [['testing.job.create' => VisibilityScope::All], 'can only be granted or not'],
]);
