<?php

use App\Models\User;
use App\Modules\Platform\Actions\RefreshAuthorization;
use App\Modules\Platform\Actions\UpdateUserRoles;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @return list<string>
 */
function roleKeysOf(User $user): array
{
    return $user->roles()->orderBy('name')->pluck('name')->all();
}

/**
 * The roles the D2 tests hand out: the system roles and a custom role that
 * grants an access-management permission.
 *
 * @return array<string, Closure(): Role>
 */
function privilegedRoles(): array
{
    return [
        'owner' => fn (): Role => Role::query()->where('name', 'owner')->first() ?? Role::factory()->template(DefaultRole::Owner)->create(),
        'admin' => fn (): Role => Role::query()->where('name', 'admin')->first() ?? Role::factory()->template(DefaultRole::Admin)->create(),
        'a role granting platform.team.update' => fn (): Role => roleWithPermissions(['platform.team.update'], ['label' => 'Team lead']),
    ];
}

it('sets the roles of a user and records the change', function () {
    $admin = adminUser();
    Role::factory()->template(DefaultRole::Manager)->create();
    Role::factory()->template(DefaultRole::Agent)->create();
    $member = userWithRole(DefaultRole::Agent);

    app(UpdateUserRoles::class)->handle($admin, $member, ['manager', 'agent']);

    expect(roleKeysOf($member))->toBe(['agent', 'manager'])
        ->and(DB::table('model_has_roles')->where('model_id', $member->id)->pluck('model_type')->unique()->all())->toBe(['platform.user']);

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.user.roles_changed')
        ->actor_id->toBe($admin->id)
        ->subject_type->toBe('platform.user')
        ->subject_id->toBe($member->id)
        ->diff->toBe(['before' => ['roles' => ['agent']], 'after' => ['roles' => ['agent', 'manager']]]);

    expect(app(RefreshAuthorization::class)->version())->toBe(1);
});

it('records nothing when the roles do not change', function () {
    $member = userWithRole(DefaultRole::Agent);

    app(UpdateUserRoles::class)->handle(null, $member, ['agent']);

    expect(AuditLog::query()->exists())->toBeFalse();
});

it('forbids users from changing their own roles, Owners included', function () {
    $owner = userWithRole(DefaultRole::Owner);
    Role::factory()->template(DefaultRole::Admin)->create();

    expect(fn () => app(UpdateUserRoles::class)->handle($owner, $owner, ['owner', 'admin']))
        ->toThrow(AuthorizationException::class, 'You cannot change your own roles.');

    expect(roleKeysOf($owner))->toBe(['owner']);
});

it('forbids a non-Owner from assigning a privileged role', function (Closure $makeActor, string $roleKey) {
    userWithRole(DefaultRole::Owner);
    $actor = $makeActor();
    $role = privilegedRoles()[$roleKey]();
    $member = User::factory()->create();
    $state = accessState();

    expect(fn () => app(UpdateUserRoles::class)->handle($actor, $member, [$role->name]))
        ->toThrow(AuthorizationException::class, "Only an Owner may assign or remove the {$role->label} role.");

    expect(accessState())->toBe($state);
})->with([
    'an Admin' => fn () => adminUser(),
    'a custom role with platform.user.update' => fn () => userWithPermissions(['platform.user.update']),
])->with(['owner', 'admin', 'a role granting platform.team.update']);

it('forbids a non-Owner from changing the roles of a user who holds a privileged role', function (string $roleKey) {
    userWithRole(DefaultRole::Owner);
    $actor = userWithPermissions(['platform.user.update']);
    $role = privilegedRoles()[$roleKey]();
    $target = userWithRole($role);
    $state = accessState();

    expect(fn () => app(UpdateUserRoles::class)->handle($actor, $target, []))
        ->toThrow(AuthorizationException::class, "Only an Owner may manage {$target->name}, who holds the {$role->label} role.");

    expect(accessState())->toBe($state);
})->with(['owner', 'admin', 'a role granting platform.team.update']);

it('lets an Owner assign and remove a privileged role', function (string $roleKey) {
    userWithRole(DefaultRole::Owner);
    $owner = userWithRole(Role::findByName('owner'));
    $role = privilegedRoles()[$roleKey]();
    $member = User::factory()->create();

    app(UpdateUserRoles::class)->handle($owner, $member, [$role->name]);
    expect(roleKeysOf($member))->toBe([$role->name]);

    app(UpdateUserRoles::class)->handle($owner, $member, []);
    expect(roleKeysOf($member))->toBe([]);
})->with(['owner', 'admin', 'a role granting platform.team.update']);

it('forbids a non-Owner from assigning a role beyond their own grants', function (array $rolePermissions, string $label) {
    registerAccessTestPermissions();
    $actor = userWithPermissions(['platform.user.update', 'testing.report.export', 'testing.deal.view.team']);
    $role = roleWithPermissions($rolePermissions, ['label' => $label]);
    $member = User::factory()->create();
    $state = accessState();

    expect(fn () => app(UpdateUserRoles::class)->handle($actor, $member, [$role->name]))
        ->toThrow(ValidationException::class, "You can only assign roles whose permissions you hold yourself. Not allowed: {$label}.");

    expect(accessState())->toBe($state);
})->with([
    'a permission the actor lacks' => [['testing.report.export', 'testing.invoice.void'], 'Billing'],
    'a wider scope than the actor holds' => [['testing.deal.view.all'], 'Sales director'],
]);

it('forbids a non-Owner from managing a user whose roles are beyond their own grants', function (Closure $wantedRoles) {
    registerAccessTestPermissions();
    $actor = userWithPermissions(['platform.user.update', 'testing.report.export']);
    $within = roleWithPermissions(['testing.report.export']);
    $target = userWithRole(roleWithPermissions(['testing.invoice.void']));
    $state = accessState();

    expect(fn () => app(UpdateUserRoles::class)->handle($actor, $target, $wantedRoles($target, $within)))
        ->toThrow(AuthorizationException::class, 'You can only manage users whose roles are within your own permissions.');

    expect(accessState())->toBe($state);
})->with([
    'removing the role' => fn (User $target, Role $within): array => [],
    'adding a role within the actor\'s grants' => fn (User $target, Role $within): array => [...roleKeysOf($target), $within->name],
]);

it('lets a non-Owner assign and remove roles within their own grants', function () {
    registerAccessTestPermissions();
    $actor = userWithPermissions(['platform.user.update', 'testing.report.export', 'testing.deal.view.all']);
    $role = roleWithPermissions(['testing.report.export', 'testing.deal.view.team']);
    $member = User::factory()->create();

    app(UpdateUserRoles::class)->handle($actor, $member, [$role->name]);
    expect(roleKeysOf($member))->toBe([$role->name]);

    app(UpdateUserRoles::class)->handle($actor, $member, []);
    expect(roleKeysOf($member))->toBe([])
        ->and(AuditLog::query()->where('event', 'platform.user.roles_changed')->count())->toBe(2);
});

it('refuses to take the Owner role from the last active Owner', function () {
    $lastOwner = userWithRole(DefaultRole::Owner);
    User::factory()->deactivated()->create()->assignRole('owner');

    expect(fn () => app(UpdateUserRoles::class)->handle(null, $lastOwner, []))
        ->toThrow(ValidationException::class, 'The last active Owner cannot lose the Owner role.');

    expect(roleKeysOf($lastOwner))->toBe(['owner']);
});

it('takes the Owner role from an Owner while another active Owner remains', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $otherOwner = userWithRole(Role::findByName('owner'));

    app(UpdateUserRoles::class)->handle($owner, $otherOwner, []);

    expect(roleKeysOf($otherOwner))->toBe([]);
});

it('rejects role keys that do not exist', function () {
    $member = userWithRole(DefaultRole::Agent);

    expect(fn () => app(UpdateUserRoles::class)->handle(null, $member, ['agent', 'wizard']))
        ->toThrow(ValidationException::class, 'These roles do not exist: wizard.');

    expect(roleKeysOf($member))->toBe(['agent']);
});
