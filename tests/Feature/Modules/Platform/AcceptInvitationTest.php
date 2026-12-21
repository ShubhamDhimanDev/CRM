<?php

use App\Models\User;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Invitation;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

/**
 * Posts the acceptance form for the token.
 */
function acceptInvitation(string $token, string $name = 'Sam Lee'): TestResponse
{
    return test()->post(route('platform.invitations.accept', $token), [
        'name' => $name,
        'password' => 'a-good-password',
        'password_confirmation' => 'a-good-password',
    ]);
}

it('shows the acceptance page for an open invitation', function () {
    Invitation::factory()->withToken('the-token')->create(['email' => 'sam@example.com', 'name' => 'Sam Lee']);

    $this->get(route('platform.invitations.show', 'the-token'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('auth/accept-invitation')
            ->where('token', 'the-token')
            ->where('invitation.email', 'sam@example.com')
            ->where('invitation.name', 'Sam Lee')
            ->where('message', null)
            ->has('passwordRules'));
});

it('shows the acceptance page when the inviter gave no name', function () {
    Invitation::factory()->withToken('the-token')->create(['name' => null]);

    $this->get(route('platform.invitations.show', 'the-token'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('auth/accept-invitation')
            ->has('invitation.email')
            ->where('invitation.name', null)
            ->where('message', null));
});

it('shows no invitation for an unknown, expired, revoked or used link', function (Closure $invitation) {
    $invitation();

    $this->get(route('platform.invitations.show', 'the-token'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('auth/accept-invitation')
            ->where('invitation', null)
            ->where('message', 'This invitation can no longer be accepted. Ask for a new one.'));
})->with([
    'unknown' => fn () => Invitation::factory()->withToken('another-token')->create(),
    'expired' => fn () => Invitation::factory()->expired()->withToken('the-token')->create(),
    'revoked' => fn () => Invitation::factory()->revoked()->withToken('the-token')->create(),
    'used' => fn () => Invitation::factory()->accepted()->withToken('the-token')->create(),
]);

it('accepts an invitation: verified user, roles, teams, primary team, sign-in and audit', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $agent = Role::factory()->template(DefaultRole::Agent)->create();
    $north = Team::factory()->create();
    $south = Team::factory()->create();
    $invitation = Invitation::factory()->invitedBy($owner)->withToken('the-token')
        ->withRoles([$agent->name])->withTeams([$south, $north])
        ->create(['email' => 'sam@example.com']);

    acceptInvitation('the-token', '  Sam Lee ')->assertRedirect(route('dashboard'));

    $user = User::query()->where('email', 'sam@example.com')->sole();
    $this->assertAuthenticatedAs($user);

    $teamIds = DB::table('team_user')->where('user_id', $user->id)->orderBy('team_id')->pluck('team_id')->all();

    expect($user)
        ->name->toBe('Sam Lee')
        ->email_verified_at->not->toBeNull()
        ->primary_team_id->toBe($south->id)
        ->and($user->roles()->pluck('name')->all())->toBe(['agent'])
        ->and($teamIds)->toEqual([$north->id, $south->id]);

    expect($invitation->refresh())
        ->accepted_at->not->toBeNull()
        ->accepted_user_id->toBe($user->id);

    expect(AuditLog::query()->orderBy('id')->pluck('event')->all())
        ->toBe(['platform.user.roles_changed', 'platform.user.teams_changed', 'platform.invitation.accepted']);

    expect(AuditLog::query()->where('event', 'platform.invitation.accepted')->sole())
        ->actor_id->toBe($user->id)
        ->subject_type->toBe('platform.invitation')
        ->subject_id->toBe($invitation->id);
});

it('rejects an expired, revoked or used link and writes nothing', function (string $state) {
    $owner = userWithRole(DefaultRole::Owner);
    Invitation::factory()->{$state}()->invitedBy($owner)->withToken('the-token')->create(['email' => 'sam@example.com']);
    $before = userAdminState();

    acceptInvitation('the-token')->assertSessionHasErrors(['token' => 'This invitation can no longer be accepted. Ask for a new one.']);

    $this->assertGuest();
    expect(userAdminState())->toBe($before);
})->with(['expired', 'revoked', 'accepted']);

it('rejects an unknown link', function () {
    acceptInvitation('no-such-token')->assertSessionHasErrors('token');

    $this->assertGuest();
    expect(User::query()->count())->toBe(0);
});

it('cannot be accepted twice', function () {
    $owner = userWithRole(DefaultRole::Owner);
    Invitation::factory()->invitedBy($owner)->withToken('the-token')->create(['email' => 'sam@example.com']);

    acceptInvitation('the-token')->assertRedirect(route('dashboard'));
    auth()->logout();

    acceptInvitation('the-token')->assertSessionHasErrors('token');
    expect(User::query()->where('email', 'sam@example.com')->count())->toBe(1);
});

it('re-checks the inviter and the invited access at acceptance (D6)', function (Closure $change) {
    registerAccessTestPermissions();
    userWithRole(DefaultRole::Owner);
    $inviterRole = roleWithPermissions(['platform.user.invite', 'testing.report.export']);
    $inviter = userWithRole($inviterRole);
    $invitedRole = roleWithPermissions(['testing.report.export']);
    $team = Team::factory()->create();
    $team->members()->attach($inviter);
    Invitation::factory()->invitedBy($inviter)->withToken('the-token')
        ->withRoles([$invitedRole->name])->withTeams([$team])
        ->create(['email' => 'sam@example.com']);

    $change($inviter, $inviterRole, $invitedRole, $team);
    $before = userAdminState();

    acceptInvitation('the-token')->assertSessionHasErrors(['token' => 'This invitation can no longer be accepted. Ask for a new one.']);

    $this->assertGuest();
    expect(userAdminState())->toBe($before);
})->with([
    'the inviter was deactivated' => fn (User $inviter) => $inviter->forceFill(['deactivated_at' => now()])->save(),
    'the inviter lost platform.user.invite' => fn (User $inviter, Role $inviterRole) => DB::table('role_has_permissions')
        ->where('role_id', $inviterRole->id)
        ->where('permission_id', Permission::findByName('platform.user.invite')->id)
        ->delete(),
    'the invited role gained a permission the inviter lacks' => fn (User $inviter, Role $inviterRole, Role $invitedRole) => grantPermissions($invitedRole, ['testing.invoice.void']),
    'the invited role became privileged' => fn (User $inviter, Role $inviterRole, Role $invitedRole) => grantPermissions($invitedRole, ['platform.team.update']),
    'the invited role was deleted' => fn (User $inviter, Role $inviterRole, Role $invitedRole) => $invitedRole->delete(),
    'the inviter left the team' => fn (User $inviter, Role $inviterRole, Role $invitedRole, Team $team) => $team->members()->detach($inviter),
    'the team was archived' => fn (User $inviter, Role $inviterRole, Role $invitedRole, Team $team) => $team->forceFill(['archived_at' => now()])->save(),
]);

it('accepts a non-Owner\'s invitation into their own team', function () {
    $inviter = userWithPermissions(['platform.user.invite']);
    $team = Team::factory()->create();
    $team->members()->attach($inviter);
    Invitation::factory()->invitedBy($inviter)->withToken('the-token')->withTeams([$team])->create(['email' => 'sam@example.com']);

    acceptInvitation('the-token')->assertRedirect(route('dashboard'));

    expect(User::query()->where('email', 'sam@example.com')->sole()->primary_team_id)->toBe($team->id);
});

it('refuses when the email got an account after the invitation was sent', function () {
    $owner = userWithRole(DefaultRole::Owner);
    Invitation::factory()->invitedBy($owner)->withToken('the-token')->create(['email' => 'sam@example.com']);
    User::factory()->create(['email' => 'sam@example.com']);
    $before = userAdminState();

    acceptInvitation('the-token')->assertSessionHasErrors(['token' => 'An account with this email already exists. Log in instead.']);

    $this->assertGuest();
    expect(userAdminState())->toBe($before);
});

it('shows the reason on the page after a refused submit', function () {
    $owner = userWithRole(DefaultRole::Owner);
    Invitation::factory()->invitedBy($owner)->withToken('the-token')->create(['email' => 'sam@example.com']);
    User::factory()->create(['email' => 'sam@example.com']);

    $this->from(route('platform.invitations.show', 'the-token'))->followingRedirects();

    acceptInvitation('the-token')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('auth/accept-invitation')
            ->where('invitation.email', 'sam@example.com')
            ->where('errors.token', 'An account with this email already exists. Log in instead.'));
});

it('accepts an Owner\'s invitation to Admin', function () {
    $owner = userWithRole(DefaultRole::Owner);
    Role::factory()->template(DefaultRole::Admin)->create();
    Invitation::factory()->invitedBy($owner)->withToken('the-token')->withRoles(['admin'])->create(['email' => 'sam@example.com']);

    acceptInvitation('the-token')->assertRedirect(route('dashboard'));

    expect(User::query()->where('email', 'sam@example.com')->sole()->roles()->pluck('name')->all())->toBe(['admin']);
});

it('validates the name and password', function () {
    Invitation::factory()->withToken('the-token')->create();

    $this->post(route('platform.invitations.accept', 'the-token'), [
        'name' => '',
        'password' => 'a-good-password',
        'password_confirmation' => 'something-else',
    ])->assertSessionHasErrors(['name', 'password']);

    $this->assertGuest();
});

it('is only for guests', function () {
    Invitation::factory()->withToken('the-token')->create();

    $this->actingAs(User::factory()->create())
        ->get(route('platform.invitations.show', 'the-token'))
        ->assertRedirect(route('dashboard'));

    acceptInvitation('the-token')->assertRedirect(route('dashboard'));

    expect(Invitation::query()->sole()->accepted_at)->toBeNull();
});

it('limits the acceptance page to 30 requests a minute per IP', function () {
    RateLimiter::clear('invitations');

    for ($i = 0; $i < 30; $i++) {
        $this->get(route('platform.invitations.show', 'guess-'.$i))->assertOk();
    }

    $this->get(route('platform.invitations.show', 'guess-30'))->assertTooManyRequests();
});
