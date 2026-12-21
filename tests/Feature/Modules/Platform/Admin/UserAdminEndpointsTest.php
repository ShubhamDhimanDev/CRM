<?php

use App\Models\User;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Invitation;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Models\Team;
use Illuminate\Support\Facades\Notification;

/*
 * The HTTP endpoints of the users admin (TASK-0020; the pages are
 * TASK-0024). The Action tests cover the rules; these prove each route
 * authorises its permission, validates its input and reaches its Action.
 */

beforeEach(function () {
    Notification::fake();
});

it('sends an invitation', function () {
    $admin = adminUser();
    $agent = Role::factory()->template(DefaultRole::Agent)->create();
    $team = Team::factory()->create();
    $team->members()->attach($admin);

    $this->actingAs($admin)
        ->from('/admin')
        ->post(route('platform.invitations.store'), [
            'email' => 'sam@example.com',
            'name' => 'Sam Lee',
            'roles' => [$agent->name],
            'teams' => [$team->id],
            'primary_team_id' => $team->id,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/admin')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Invitation sent to sam@example.com.']);

    expect(Invitation::query()->sole())
        ->email->toBe('sam@example.com')
        ->role_names->toBe(['agent'])
        ->team_ids->toBe([$team->id]);
});

it('validates the invitation input', function () {
    $this->actingAs(adminUser())
        ->post(route('platform.invitations.store'), [
            'email' => 'not-an-email',
            'roles' => 'agent',
            'teams' => [1],
        ])
        ->assertSessionHasErrors(['email', 'roles', 'primary_team_id']);

    $this->actingAs(adminUser())
        ->post(route('platform.invitations.store'), ['email' => 'sam@example.com', 'roles' => [], 'teams' => []])
        ->assertSessionHasErrors(['roles' => 'Choose at least one role.']);

    expect(Invitation::query()->exists())->toBeFalse();
});

it('resends and revokes an invitation', function () {
    $admin = adminUser();
    $invitation = Invitation::factory()->withRoles([anyRoleName()])->invitedBy($admin)->create(['email' => 'sam@example.com']);

    $this->actingAs($admin)->post(route('platform.invitations.resend', $invitation))->assertSessionHasNoErrors()->assertRedirect();
    invitationTokenSentTo('sam@example.com');

    $this->actingAs($admin)->delete(route('platform.invitations.destroy', $invitation))->assertSessionHasNoErrors()->assertRedirect();
    expect($invitation->refresh()->isRevoked())->toBeTrue();
});

it('changes a user\'s roles and teams, and deactivates and reactivates them', function () {
    $admin = adminUser();
    $agent = Role::factory()->template(DefaultRole::Agent)->create();
    $team = Team::factory()->withMembers([$admin])->create();
    $member = User::factory()->create();

    $this->actingAs($admin)->put(route('platform.users.roles.update', $member), ['roles' => [$agent->name]])->assertSessionHasNoErrors();
    expect($member->roles()->pluck('name')->all())->toBe(['agent']);

    $this->actingAs($admin)->put(route('platform.users.teams.update', $member), [
        'teams' => [$team->id],
        'managed_teams' => [$team->id],
        'primary_team_id' => $team->id,
    ])->assertSessionHasNoErrors();
    expect($member->refresh()->primary_team_id)->toBe($team->id);

    $this->actingAs($admin)->post(route('platform.users.deactivate', $member))->assertSessionHasNoErrors();
    expect($member->refresh()->deactivated_at)->not->toBeNull();

    $this->actingAs($admin)->post(route('platform.users.reactivate', $member))->assertSessionHasNoErrors();
    expect($member->refresh()->deactivated_at)->toBeNull();
});

it('turns Action refusals into errors under the field or a 403', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $member = User::factory()->create();

    $this->actingAs($owner)
        ->from('/admin')
        ->put(route('platform.users.roles.update', $member), ['roles' => ['ghost']])
        ->assertRedirect('/admin')
        ->assertSessionHasErrors(['roles' => 'These roles do not exist: ghost.']);

    $this->actingAs($owner)->post(route('platform.users.deactivate', $owner))->assertForbidden();
    expect($owner->refresh()->deactivated_at)->toBeNull();
});

it('refuses users without the route\'s permission', function (string $method, Closure $route, string $permission) {
    $member = User::factory()->create();
    $invitation = Invitation::factory()->create();
    $actor = userWithPermissions([$permission === 'platform.user.invite' ? 'platform.user.update' : 'platform.user.invite']);

    $this->actingAs($actor)->{$method}($route($member, $invitation), [])->assertForbidden();
})->with([
    'invite' => ['post', fn (User $member, Invitation $invitation) => route('platform.invitations.store'), 'platform.user.invite'],
    'resend' => ['post', fn (User $member, Invitation $invitation) => route('platform.invitations.resend', $invitation), 'platform.user.invite'],
    'revoke' => ['delete', fn (User $member, Invitation $invitation) => route('platform.invitations.destroy', $invitation), 'platform.user.invite'],
    'roles' => ['put', fn (User $member) => route('platform.users.roles.update', $member), 'platform.user.update'],
    'teams' => ['put', fn (User $member) => route('platform.users.teams.update', $member), 'platform.user.update'],
    'deactivate' => ['post', fn (User $member) => route('platform.users.deactivate', $member), 'platform.user.update'],
    'reactivate' => ['post', fn (User $member) => route('platform.users.reactivate', $member), 'platform.user.update'],
]);

it('sends guests to the sign-in page', function () {
    $this->post(route('platform.invitations.store'))->assertRedirect(route('login'));
});
