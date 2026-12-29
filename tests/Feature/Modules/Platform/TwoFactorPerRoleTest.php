<?php

use App\Models\User;
use App\Modules\Platform\Actions\SetRoleTwoFactor;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Two-factor login per role (DES-0003 "2FA per role", TASK-0141).
 */
it('lets an Owner require two-factor login for a role and records it', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $role = Role::factory()->create(['name' => 'sales_lead', 'label' => 'Sales lead']);

    $this->actingAs($owner)
        ->from(route('platform.roles.index'))
        ->put(route('platform.roles.two_factor.update', $role), ['is_required' => true])
        ->assertRedirect(route('platform.roles.index'));

    expect($role->fresh()->requires_two_factor)->toBeTrue();

    expect(AuditLog::query()->where('event', 'platform.role.two_factor_changed')->sole())
        ->actor_id->toBe($owner->id)
        ->subject_id->toBe($role->id)
        ->diff->toBe([
            'before' => ['requires_two_factor' => false],
            'after' => ['requires_two_factor' => true],
        ]);
});

it('records nothing when the requirement stays the same', function () {
    $role = Role::factory()->requiresTwoFactor()->create();

    app(SetRoleTwoFactor::class)->handle(null, $role, true);

    expect(AuditLog::query()->where('event', 'platform.role.two_factor_changed')->exists())->toBeFalse();
});

it('refuses an Admin, who may change roles but not this', function () {
    $role = Role::factory()->requiresTwoFactor()->create();

    expect(fn () => app(SetRoleTwoFactor::class)->handle(adminUser(), $role, false))
        ->toThrow(AuthorizationException::class);

    expect($role->fresh()->requires_two_factor)->toBeTrue();
});

it('leads a user without two-factor login to the security settings when any of their roles requires it', function () {
    $user = userWithRole(DefaultRole::Agent);

    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $user->assignRole(Role::factory()->requiresTwoFactor()->create());

    $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(route('security.edit'));
    $this->actingAs($user->fresh())->getJson(route('dashboard'))->assertForbidden();
});

it('lets a user whose role requires it sign out', function () {
    $user = userWithRole(Role::factory()->requiresTwoFactor()->create());

    $this->actingAs($user)->post(route('logout'))->assertRedirect();

    $this->assertGuest();
});

it('opens every page again once two-factor login is set up', function () {
    $user = User::factory()->withTwoFactor()->create()
        ->assignRole(Role::factory()->requiresTwoFactor()->create());

    $this->actingAs($user)->get(route('dashboard'))->assertOk();
});

it('records that two-factor login of a user was reset from the server', function () {
    $user = User::factory()->withTwoFactor()->create();

    $this->artisan('crm:two-factor:reset', ['email' => $user->email])
        ->expectsConfirmation("Turn off two-factor login of {$user->name} <{$user->email}>?", 'yes')
        ->assertSuccessful();

    expect($user->fresh()->two_factor_secret)->toBeNull()
        ->and(AuditLog::query()->where('event', 'platform.user.two_factor_reset')->sole()->subject_id)->toBe($user->id);
});
