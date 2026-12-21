<?php

use App\Models\User;
use App\Modules\Platform\Actions\DeactivateUser;
use App\Modules\Platform\Actions\ReactivateUser;
use App\Modules\Platform\Actions\RefreshAuthorization;
use App\Modules\Platform\Actions\UpdateUserRoles;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

it('deactivates a user and records it', function () {
    $admin = adminUser();
    $member = userWithRole(DefaultRole::Agent);

    app(DeactivateUser::class)->handle($admin, $member);

    expect($member->refresh()->deactivated_at)->not->toBeNull()
        ->and(AuditLog::query()->sole())
        ->event->toBe('platform.user.deactivated')
        ->actor_id->toBe($admin->id)
        ->subject_type->toBe('platform.user')
        ->subject_id->toBe($member->id)
        ->and(app(RefreshAuthorization::class)->version())->toBe(1);
});

it('ends the user\'s remembered sign-ins and stored sessions, and nobody else\'s', function () {
    config(['session.driver' => 'database']);
    $admin = adminUser();
    $member = userWithRole(DefaultRole::Agent);
    $adminToken = $admin->remember_token;
    $memberToken = $member->remember_token;
    foreach (['member-laptop' => $member, 'member-phone' => $member, 'admin-laptop' => $admin] as $id => $user) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
    }

    app(DeactivateUser::class)->handle($admin, $member);

    expect(DB::table('sessions')->pluck('id')->all())->toBe(['admin-laptop'])
        ->and($member->refresh()->remember_token)->not->toBe($memberToken)->not->toBeEmpty()
        ->and($admin->refresh()->remember_token)->toBe($adminToken);
});

it('reactivates a user and records it', function () {
    $admin = adminUser();
    $member = User::factory()->deactivated()->create();

    app(ReactivateUser::class)->handle($admin, $member);

    expect($member->refresh()->deactivated_at)->toBeNull()
        ->and(AuditLog::query()->sole())
        ->event->toBe('platform.user.reactivated')
        ->actor_id->toBe($admin->id)
        ->subject_id->toBe($member->id);
});

it('records nothing when the state does not change', function (string $action, Closure $makeUser) {
    $admin = adminUser();
    $member = $makeUser();
    $before = userAdminState();

    app($action)->handle($admin, $member);

    expect(userAdminState())->toBe($before);
})->with([
    'deactivating a deactivated user' => [DeactivateUser::class, fn () => User::factory()->deactivated()->create()],
    'reactivating an active user' => [ReactivateUser::class, fn () => User::factory()->create()],
]);

it('forbids users from deactivating themselves, Owners included', function () {
    userWithRole(DefaultRole::Owner);
    $owner = userWithRole(Role::findByName('owner'));
    $before = userAdminState();

    expect(fn () => app(DeactivateUser::class)->handle($owner, $owner))
        ->toThrow(AuthorizationException::class, 'You cannot deactivate your own account.');

    expect(userAdminState())->toBe($before);
});

it('refuses to deactivate the last active Owner', function () {
    $lastOwner = userWithRole(DefaultRole::Owner);
    User::factory()->deactivated()->create()->assignRole('owner');
    $before = userAdminState();

    expect(fn () => app(DeactivateUser::class)->handle(null, $lastOwner))
        ->toThrow(ValidationException::class, 'The last active Owner cannot be deactivated.');

    expect(userAdminState())->toBe($before);
});

it('lets an Owner deactivate another Owner while one stays active', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $otherOwner = userWithRole(Role::findByName('owner'));

    app(DeactivateUser::class)->handle($owner, $otherOwner);

    expect($otherOwner->refresh()->deactivated_at)->not->toBeNull();
});

it('refuses to demote the last active Owner', function () {
    $lastOwner = userWithRole(DefaultRole::Owner);
    $before = userAdminState();

    expect(fn () => app(UpdateUserRoles::class)->handle(null, $lastOwner, []))
        ->toThrow(ValidationException::class, 'The last active Owner cannot lose the Owner role.');

    expect(userAdminState())->toBe($before);
});

it('forbids a non-Owner from deactivating or reactivating a user who holds a privileged role (D2)', function (string $action, Closure $makeRole) {
    userWithRole(DefaultRole::Owner);
    $actor = adminUser();
    $role = $makeRole();
    $target = userWithRole($role);
    if ($action === ReactivateUser::class) {
        $target->forceFill(['deactivated_at' => now()])->save();
    }
    $before = userAdminState();

    expect(fn () => app($action)->handle($actor, $target))
        ->toThrow(AuthorizationException::class, "Only an Owner may manage {$target->name}, who holds the {$role->label} role.");

    expect(userAdminState())->toBe($before);
})->with([DeactivateUser::class, ReactivateUser::class])->with([
    'owner' => fn (): Role => Role::findByName('owner'),
    'admin' => fn (): Role => Role::findByName('admin'),
    'a role granting platform.user.invite' => fn (): Role => roleWithPermissions(['platform.user.invite'], ['label' => 'Recruiter']),
]);

it('forbids a non-Owner from deactivating a user whose roles are beyond their grants (D3)', function () {
    registerAccessTestPermissions();
    $actor = userWithPermissions(['platform.user.update', 'testing.report.export']);
    $target = userWithRole(roleWithPermissions(['testing.invoice.void']));
    $before = userAdminState();

    expect(fn () => app(DeactivateUser::class)->handle($actor, $target))
        ->toThrow(AuthorizationException::class, 'You can only manage users whose roles are within your own permissions.');

    expect(userAdminState())->toBe($before);
});

it('lets a non-Owner deactivate a user whose roles are within their grants', function () {
    registerAccessTestPermissions();
    $actor = userWithPermissions(['platform.user.update', 'testing.report.export']);
    $target = userWithRole(roleWithPermissions(['testing.report.export']));

    app(DeactivateUser::class)->handle($actor, $target);

    expect($target->refresh()->deactivated_at)->not->toBeNull();
});
