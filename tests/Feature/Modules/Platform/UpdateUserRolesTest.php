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

it('sets the roles of a user and records the change', function () {
    $admin = userWithRole(DefaultRole::Admin);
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

it('forbids anyone but an Owner from granting or revoking the Owner role', function (Closure $makeTarget, array $roles) {
    userWithRole(DefaultRole::Owner);
    $admin = userWithRole(DefaultRole::Admin);
    $target = $makeTarget();
    $before = roleKeysOf($target);

    expect(fn () => app(UpdateUserRoles::class)->handle($admin, $target, $roles))
        ->toThrow(AuthorizationException::class, 'Only an Owner may grant or revoke the Owner role.');

    expect(roleKeysOf($target))->toBe($before);
})->with([
    'granting' => [fn () => userWithRole(DefaultRole::Admin), ['admin', 'owner']],
    'revoking' => [fn () => userWithRole(DefaultRole::Owner), []],
]);

it('does not give a deactivated Owner Owner powers as the actor', function () {
    userWithRole(DefaultRole::Owner);
    $deactivatedOwner = User::factory()->deactivated()->create()->assignRole('owner');
    $member = User::factory()->create();

    expect(fn () => app(UpdateUserRoles::class)->handle($deactivatedOwner, $member, ['owner']))
        ->toThrow(AuthorizationException::class, 'Only an Owner may grant or revoke the Owner role.');

    expect(roleKeysOf($member))->toBe([]);
});

it('lets an Owner make another user an Owner', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $member = User::factory()->create();

    app(UpdateUserRoles::class)->handle($owner, $member, ['owner']);

    expect(roleKeysOf($member))->toBe(['owner']);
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
