<?php

use App\Models\User;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Invitation;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\Queries\UserDirectory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The users page (TASK-0024): the list, its filters, and what it offers the
 * signed-in user. The access Actions decide; their own tests cover the rules.
 */

/**
 * The users page's props for the given user.
 *
 * @param  array<string, mixed>  $query
 * @return array<string, mixed>
 */
function usersPageProps(User $actor, array $query = []): array
{
    return test()->actingAs($actor)
        ->get(route('platform.users.index', $query))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('platform/admin/users'))
        ->inertiaProps();
}

it('refuses users without platform.user.view with 403', function () {
    $this->actingAs(userWithPermissions(['platform.team.view']))
        ->get(route('platform.users.index'))
        ->assertForbidden();
});

it('lists a user with their roles, teams and primary team', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $agent = userWithRole(DefaultRole::Agent);
    [$north, $south] = Team::factory()->count(2)->create();
    $north->members()->attach($agent);
    $south->members()->attach($agent, ['is_manager' => true]);
    $agent->forceFill(['name' => 'Sam Lee', 'email' => 'sam@example.com', 'primary_team_id' => $south->id])->save();

    $users = collect(usersPageProps($owner)['users']['data'])->keyBy('id');

    expect($users[$agent->id])->toBe([
        'id' => $agent->id,
        'name' => 'Sam Lee',
        'email' => 'sam@example.com',
        'roles' => [['name' => 'agent', 'label' => 'Agent']],
        'teams' => [
            ['id' => $north->id, 'isManager' => false],
            ['id' => $south->id, 'isManager' => true],
        ],
        'primaryTeamId' => $south->id,
        'isActive' => true,
        'isSelf' => false,
        'can' => ['updateRoles' => true, 'updateTeams' => true, 'updateStatus' => true],
        'blockedReason' => null,
    ]);
});

it('offers exactly the changes the server accepts, with the reason for the rest', function (Closure $makeActor, Closure $makeTarget, array $can, ?string $reason) {
    registerAccessTestPermissions();
    $actor = $makeActor();
    $target = $makeTarget($actor);

    $user = collect(usersPageProps($actor)['users']['data'])->firstWhere('id', $target->id);

    expect($user['can'])->toBe($can)
        ->and($user['blockedReason'])->toBe($reason);

    $roles = $this->put(route('platform.users.roles.update', $target), ['roles' => array_column($user['roles'], 'name')]);
    $teams = $this->put(route('platform.users.teams.update', $target), ['teams' => [], 'managed_teams' => [], 'primary_team_id' => null]);
    $status = $this->post(route('platform.users.deactivate', $target));

    expect($roles->status())->toBe($can['updateRoles'] ? 302 : 403)
        ->and($teams->status())->toBe($can['updateTeams'] ? 302 : 403)
        ->and($status->status())->toBe($can['updateStatus'] ? 302 : 403)
        ->and($target->refresh()->deactivated_at !== null)->toBe($can['updateStatus']);
})->with([
    'an Owner on themselves' => [
        fn () => userWithRole(DefaultRole::Owner),
        fn (User $actor) => $actor,
        ['updateRoles' => false, 'updateTeams' => true, 'updateStatus' => false],
        'You cannot change your own roles or deactivate your own account.',
    ],
    'an Admin on themselves' => [
        fn () => adminUser(),
        fn (User $actor) => $actor,
        ['updateRoles' => false, 'updateTeams' => false, 'updateStatus' => false],
        'You cannot change your own access.',
    ],
    'an Admin on an Owner' => [
        fn () => adminUser(),
        fn () => tap(userWithRole(DefaultRole::Owner))->update(['name' => 'Olive']),
        ['updateRoles' => false, 'updateTeams' => false, 'updateStatus' => false],
        'Only an Owner may manage Olive, who holds the Owner role.',
    ],
    'an Admin on a user beyond their grants' => [
        fn () => adminUser(),
        fn () => userWithPermissions(['testing.invoice.void']),
        ['updateRoles' => false, 'updateTeams' => false, 'updateStatus' => false],
        'You can only manage users whose roles are within your own permissions.',
    ],
    'an Admin on a user within their grants' => [
        fn () => adminUser(),
        fn () => userWithPermissions(['platform.user.view']),
        ['updateRoles' => true, 'updateTeams' => true, 'updateStatus' => true],
        null,
    ],
    'a viewer on another user' => [
        fn () => userWithPermissions(['platform.user.view']),
        fn () => userWithRole(DefaultRole::Agent),
        ['updateRoles' => false, 'updateTeams' => false, 'updateStatus' => false],
        null,
    ],
]);

it('hides the invitations and roles from a user who may only view', function () {
    Invitation::factory()->create();

    $props = usersPageProps(userWithPermissions(['platform.user.view']));

    expect($props['invitations'])->toBeNull()
        ->and($props['roles'])->toBe([])
        ->and($props['can'])->toBe(['invite' => false, 'addToAnyTeam' => false, 'update' => false]);
});

it('offers a non-Owner only the roles they may assign and the teams they may add people to', function () {
    registerAccessTestPermissions();
    $admin = adminUser();
    roleWithPermissions(['testing.invoice.void']);
    $viewer = roleWithPermissions(['platform.user.view'], ['label' => 'Viewer']);
    $branch = Team::factory()->create();
    $crew = Team::factory()->create(['parent_id' => $branch->id]);
    Team::factory()->create();
    $branch->members()->attach($admin);

    $props = usersPageProps($admin);

    expect($props['roles'])->toBe([
        ['name' => $viewer->name, 'label' => 'Viewer', 'privileged' => false, 'assignable' => true],
    ])
        ->and($props['joinableTeamIds'])->toEqualCanonicalizing([$branch->id, $crew->id])
        ->and($props['teams'])->toHaveCount(3);
});

it('offers an Owner every role and every active team', function () {
    $owner = userWithRole(DefaultRole::Owner);
    adminUser();
    $team = Team::factory()->create();
    Team::factory()->archived()->create();

    $props = usersPageProps($owner);

    expect(array_column($props['roles'], 'privileged', 'name'))->toBe(['admin' => true, 'owner' => true])
        ->and($props['joinableTeamIds'])->toBe([$team->id])
        ->and($props['can']['addToAnyTeam'])->toBeTrue();
});

it('lists only open invitations and what may be done with them', function () {
    $admin = adminUser();
    [$own, $other] = Team::factory()->count(2)->create();
    $own->members()->attach($admin);
    $role = roleWithPermissions(['platform.user.view'], ['label' => 'Viewer']);
    Invitation::factory()->create(['accepted_at' => now()]);
    Invitation::factory()->create(['revoked_at' => now()]);
    $mine = Invitation::factory()->expired()->withRoles([$role->name])->withTeams([$own])->create();
    $elsewhere = Invitation::factory()->withRoles([$role->name])->withTeams([$other])->create();
    $privileged = Invitation::factory()->withRoles(['admin'])->create();

    $invitations = collect(usersPageProps($admin)['invitations']['data'])->keyBy('id');

    expect($invitations->keys()->all())->toBe([$privileged->id, $elsewhere->id, $mine->id])
        ->and($invitations[$mine->id])->toMatchArray([
            'roles' => [['name' => $role->name, 'label' => 'Viewer']],
            'teamIds' => [$own->id],
            'isExpired' => true,
            'canResend' => true,
            'canRevoke' => true,
        ])
        ->and($invitations[$elsewhere->id])->toMatchArray(['isExpired' => false, 'canResend' => false, 'canRevoke' => true])
        ->and($invitations[$privileged->id])->toMatchArray(['canResend' => false, 'canRevoke' => false])
        ->and($invitations[$mine->id])->not->toHaveKey('token_hash');
});

it('does not offer to resend an invitation the server would refuse, even to an Owner', function (Closure $makeInvitation) {
    Notification::fake();
    $owner = userWithRole(DefaultRole::Owner);
    $invitation = $makeInvitation();

    $props = usersPageProps($owner)['invitations']['data'][0];

    expect($props)->toMatchArray(['id' => $invitation->id, 'canResend' => false, 'canRevoke' => true]);
    $this->post(route('platform.invitations.resend', $invitation))->assertSessionHasErrors();
    $this->delete(route('platform.invitations.destroy', $invitation))->assertSessionHasNoErrors();
})->with([
    'without a role' => fn () => Invitation::factory()->create(),
    'with a deleted role' => fn () => Invitation::factory()->withRoles(['ghost'])->create(),
    'into an archived team' => fn () => Invitation::factory()->withRoles([anyRoleName()])->withTeams([Team::factory()->archived()->create()])->create(),
]);

it('filters the users by search, status and team', function (Closure $query, array $names) {
    $owner = userWithRole(DefaultRole::Owner);
    $owner->update(['name' => 'Olive Owner', 'email' => 'olive@example.com']);
    $sam = User::factory()->create(['name' => 'Sam Lee', 'email' => 'sam@example.com']);
    User::factory()->create(['name' => 'Kim_Doe', 'email' => 'kim@example.org', 'deactivated_at' => now()]);
    $team = Team::factory()->create();
    $team->members()->attach($sam);

    $props = usersPageProps($owner, $query($team));

    expect(array_column($props['users']['data'], 'name'))->toBe($names);
})->with([
    'everyone, deactivated last' => [fn () => [], ['Olive Owner', 'Sam Lee', 'Kim_Doe']],
    'part of a name, in another case' => [fn () => ['search' => 'LEE'], ['Sam Lee']],
    'part of an email' => [fn () => ['search' => 'example.org'], ['Kim_Doe']],
    'a wildcard is plain text' => [fn () => ['search' => '_'], ['Kim_Doe']],
    'active' => [fn () => ['status' => 'active'], ['Olive Owner', 'Sam Lee']],
    'deactivated' => [fn () => ['status' => 'deactivated'], ['Kim_Doe']],
    'a list as the search is ignored' => [fn () => ['search' => ['x']], ['Olive Owner', 'Sam Lee', 'Kim_Doe']],
    'broken text as the search is ignored' => [fn () => ['search' => "\xFF"], ['Olive Owner', 'Sam Lee', 'Kim_Doe']],
    'an unknown status is ignored' => [fn () => ['status' => 'gone'], ['Olive Owner', 'Sam Lee', 'Kim_Doe']],
    'a team' => [fn (Team $team) => ['team' => $team->id], ['Sam Lee']],
]);

it('paginates the users and keeps the filters in the links', function () {
    $owner = userWithRole(DefaultRole::Owner);
    User::factory()->count(UserDirectory::PER_PAGE)->create();

    $users = usersPageProps($owner, ['status' => 'active'])['users'];

    expect($users['data'])->toHaveCount(UserDirectory::PER_PAGE)
        ->and($users['total'])->toBe(UserDirectory::PER_PAGE + 1)
        ->and($users['next_page_url'])->toContain('status=active');
});

it('shows the last page when the requested one no longer exists', function () {
    $owner = userWithRole(DefaultRole::Owner);
    User::factory()->count(UserDirectory::PER_PAGE)->create();
    Invitation::factory()->count(UserDirectory::PER_PAGE + 1)->invitedBy($owner)->create();

    $props = usersPageProps($owner, ['page' => 9, 'invitations' => 9]);

    expect($props['users'])->toMatchArray(['current_page' => 2, 'last_page' => 2])
        ->and($props['users']['data'])->toHaveCount(1)
        ->and($props['invitations'])->toMatchArray(['current_page' => 2, 'last_page' => 2])
        ->and($props['invitations']['data'])->toHaveCount(1)
        ->and($props['invitations']['prev_page_url'])->toContain('invitations=1')->toContain('page=9');
});

it('runs the same number of queries however many users, roles, teams and invitations there are', function () {
    $admin = adminUser();
    $countQueries = function () use ($admin): int {
        usersPageProps($admin); // Refills the permission cache, which new roles empty.
        DB::flushQueryLog();
        DB::enableQueryLog();
        usersPageProps($admin);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $addRows = function (): void {
        $role = roleWithPermissions(['platform.user.view']);
        $team = Team::factory()->create();
        $team->members()->attach(userWithRole($role));
        Invitation::factory()->withRoles([$role->name])->withTeams([$team])->create();
    };
    $addRows();
    $few = $countQueries();

    foreach (range(1, 5) as $ignored) {
        $addRows();
    }

    expect($countQueries())->toBe($few);
});
