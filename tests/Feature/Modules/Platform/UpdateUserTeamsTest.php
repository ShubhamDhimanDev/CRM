<?php

use App\Models\User;
use App\Modules\Platform\Actions\RefreshAuthorization;
use App\Modules\Platform\Actions\UpdateUserTeams;
use App\Modules\Platform\Data\UserTeamsData;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Events\TeamMembershipChanged;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Models\Team;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/**
 * The user's memberships: whether they manage each team, keyed by team id.
 *
 * @return array<int, bool>
 */
function membershipsOf(User $user): array
{
    return DB::table('team_user')
        ->where('user_id', $user->id)
        ->orderBy('team_id')
        ->pluck('is_manager', 'team_id')
        ->map(fn (mixed $isManager): bool => (bool) $isManager)
        ->all();
}

it('sets the teams, managed teams and primary team of a user and records the change', function () {
    Event::fake([TeamMembershipChanged::class]);
    $admin = adminUser();
    $north = Team::factory()->withMembers([$admin])->create();
    $south = Team::factory()->childOf($north)->create();
    $member = User::factory()->create();

    app(UpdateUserTeams::class)->handle($admin, $member, new UserTeamsData([$south->id, $north->id], $south->id, [$north->id]));

    expect(membershipsOf($member))->toBe([$north->id => true, $south->id => false])
        ->and($member->fresh()->primary_team_id)->toBe($south->id);

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.user.teams_changed')
        ->actor_id->toBe($admin->id)
        ->subject_type->toBe('platform.user')
        ->subject_id->toBe($member->id)
        ->diff->toBe([
            'before' => ['teams' => [], 'managed_teams' => [], 'primary_team_id' => null],
            'after' => ['teams' => [$north->id, $south->id], 'managed_teams' => [$north->id], 'primary_team_id' => $south->id],
        ]);

    expect(app(RefreshAuthorization::class)->version())->toBe(1);
    Event::assertDispatched(TeamMembershipChanged::class, fn (TeamMembershipChanged $event): bool => $event->userId === $member->id && $event->actorId === $admin->id);
});

it('changes memberships and records only the changed keys', function () {
    $north = Team::factory()->create();
    $south = Team::factory()->create();
    $member = User::factory()->create();
    $north->members()->attach($member->id, ['is_manager' => true]);
    $member->forceFill(['primary_team_id' => $north->id])->save();

    app(UpdateUserTeams::class)->handle(null, $member, new UserTeamsData([$north->id, $south->id], $north->id, []));

    expect(membershipsOf($member))->toBe([$north->id => false, $south->id => false]);

    expect(AuditLog::query()->sole()->diff)->toBe([
        'before' => ['teams' => [$north->id], 'managed_teams' => [$north->id]],
        'after' => ['teams' => [$north->id, $south->id], 'managed_teams' => []],
    ]);
});

it('removes every team and the primary team', function () {
    $member = User::factory()->create();
    Team::factory()->withMembers([$member])->create();

    app(UpdateUserTeams::class)->handle(null, $member, new UserTeamsData([], null));

    expect(membershipsOf($member))->toBe([])
        ->and($member->fresh()->primary_team_id)->toBeNull();
});

it('records nothing when the memberships do not change', function () {
    Event::fake([TeamMembershipChanged::class]);
    $member = User::factory()->create();
    $team = Team::factory()->withMembers([$member])->create();

    app(UpdateUserTeams::class)->handle(null, $member, new UserTeamsData([$team->id], $team->id));

    expect(AuditLog::query()->exists())->toBeFalse();
    Event::assertNotDispatched(TeamMembershipChanged::class);
});

it('keeps a membership of a team archived since', function () {
    $member = User::factory()->create();
    $archived = Team::factory()->withMembers([$member])->create();
    $archived->forceFill(['archived_at' => now()])->save();
    $active = Team::factory()->create();

    app(UpdateUserTeams::class)->handle(null, $member, new UserTeamsData([$archived->id, $active->id], $archived->id));

    expect(array_keys(membershipsOf($member)))->toBe([$archived->id, $active->id]);
});

it('rejects invalid memberships', function (Closure $makeData, string $field, string $message) {
    $member = User::factory()->create();
    $current = Team::factory()->withMembers([$member])->create();
    $data = $makeData($current);
    $state = accessState();

    expect(fn () => app(UpdateUserTeams::class)->handle(null, $member, $data))
        ->toThrow(function (ValidationException $exception) use ($field, $message): void {
            expect($exception->errors())->toBe([$field => [$message]]);
        });

    expect(accessState())->toBe($state);
})->with([
    'a team that does not exist' => [
        fn (Team $current): UserTeamsData => new UserTeamsData([$current->id, 999999], $current->id),
        'teams', 'These teams do not exist: 999999.',
    ],
    'joining an archived team' => [
        fn (Team $current): UserTeamsData => new UserTeamsData(
            [$current->id, Team::factory()->archived()->create(['name' => 'Old branch'])->id],
            $current->id,
        ),
        'teams', 'Users cannot join an archived team: Old branch.',
    ],
    'managing a team they do not belong to' => [
        fn (Team $current): UserTeamsData => new UserTeamsData([$current->id], $current->id, [Team::factory()->create()->id]),
        'managed_teams', 'A user can only manage teams they belong to.',
    ],
    'no primary team' => [
        fn (Team $current): UserTeamsData => new UserTeamsData([$current->id, Team::factory()->create()->id], null),
        'primary_team_id', 'The primary team must be one of the user\'s teams.',
    ],
    'a primary team they do not belong to' => [
        fn (Team $current): UserTeamsData => new UserTeamsData([$current->id], Team::factory()->create()->id),
        'primary_team_id', 'The primary team must be one of the user\'s teams.',
    ],
    'a primary team without teams' => [
        fn (Team $current): UserTeamsData => new UserTeamsData([], $current->id),
        'primary_team_id', 'A user without teams has no primary team.',
    ],
]);

it('refuses to make an archived team the new primary team', function () {
    $member = User::factory()->create();
    $primary = Team::factory()->withMembers([$member])->create();
    $archived = Team::factory()->create();
    $archived->members()->attach($member->id);
    $archived->forceFill(['archived_at' => now()])->save();
    $state = accessState();

    expect(fn () => app(UpdateUserTeams::class)->handle(null, $member, new UserTeamsData([$primary->id, $archived->id], $archived->id)))
        ->toThrow(ValidationException::class, 'An archived team cannot become a primary team.');

    expect(accessState())->toBe($state);
});

it('forbids a non-Owner from changing their own teams or primary team', function (Closure $makeData) {
    $actor = adminUser();
    $north = Team::factory()->withMembers([$actor])->create();
    $south = Team::factory()->create();
    $south->members()->attach($actor->id);
    $data = $makeData($north, $south);
    $state = accessState();

    expect(fn () => app(UpdateUserTeams::class)->handle($actor, $actor, $data))
        ->toThrow(AuthorizationException::class, 'You cannot change your own teams.');

    expect(accessState())->toBe($state);
})->with([
    'joining another team' => fn (Team $north, Team $south): UserTeamsData => new UserTeamsData(
        [$north->id, $south->id, Team::factory()->create()->id],
        $north->id,
    ),
    'leaving a team' => fn (Team $north, Team $south): UserTeamsData => new UserTeamsData([$north->id], $north->id),
    'changing only the primary team' => fn (Team $north, Team $south): UserTeamsData => new UserTeamsData([$north->id, $south->id], $south->id),
]);

it('lets an Owner change their own teams', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $team = Team::factory()->create();

    app(UpdateUserTeams::class)->handle($owner, $owner, new UserTeamsData([$team->id], $team->id));

    expect(array_keys(membershipsOf($owner)))->toBe([$team->id])
        ->and($owner->fresh()->primary_team_id)->toBe($team->id);
});

it('forbids a non-Owner from changing the teams of a user who holds a privileged role', function (Closure $makeRole) {
    $actor = adminUser();
    $role = $makeRole();
    $target = userWithRole($role);
    $team = Team::factory()->create();
    $state = accessState();

    expect(fn () => app(UpdateUserTeams::class)->handle($actor, $target, new UserTeamsData([$team->id], $team->id)))
        ->toThrow(AuthorizationException::class, "Only an Owner may manage {$target->name}, who holds the {$role->label} role.");

    expect(accessState())->toBe($state);
})->with([
    'owner' => fn (): Role => Role::factory()->template(DefaultRole::Owner)->create(),
    'admin' => fn (): Role => Role::query()->where('name', 'admin')->sole(),
    'a role granting platform.team.update' => fn (): Role => roleWithPermissions(['platform.team.update'], ['label' => 'Team lead']),
]);

it('lets an Owner change the teams of a user who holds a privileged role', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $target = adminUser();
    $team = Team::factory()->create();

    app(UpdateUserTeams::class)->handle($owner, $target, new UserTeamsData([$team->id], $team->id));

    expect(array_keys(membershipsOf($target)))->toBe([$team->id]);
});

it('forbids a non-Owner from changing the teams of a user whose roles are beyond their own grants', function () {
    registerAccessTestPermissions();
    $actor = adminUser();
    $target = userWithPermissions(['testing.invoice.void']);
    $team = Team::factory()->create();
    $state = accessState();

    expect(fn () => app(UpdateUserTeams::class)->handle($actor, $target, new UserTeamsData([$team->id], $team->id)))
        ->toThrow(AuthorizationException::class, 'You can only manage users whose roles are within your own permissions.');

    expect(accessState())->toBe($state);
});

it('lets a non-Owner change the teams of a user whose roles are within their own grants', function () {
    $actor = adminUser();
    $target = userWithPermissions(['platform.team.view']);
    $team = Team::factory()->withMembers([$actor])->create();

    app(UpdateUserTeams::class)->handle($actor, $target, new UserTeamsData([$team->id], $team->id));

    expect(array_keys(membershipsOf($target)))->toBe([$team->id]);
});

it('lets a holder of platform.user.update change the teams of a user within their own grants', function () {
    $actor = userWithPermissions(['platform.user.update', 'platform.team.view']);
    $target = userWithPermissions(['platform.team.view']);
    $team = Team::factory()->withMembers([$actor])->create();

    app(UpdateUserTeams::class)->handle($actor, $target, new UserTeamsData([$team->id], $team->id));

    expect(array_keys(membershipsOf($target)))->toBe([$team->id])
        ->and($target->fresh()->primary_team_id)->toBe($team->id);
});

it('refuses a non-Owner who adds someone to a team outside their own teams (D9)', function (Closure $makeTeam) {
    $actor = adminUser();
    $region = Team::factory()->create();
    $own = Team::factory()->childOf($region)->withMembers([$actor])->create();
    $target = User::factory()->create();
    $team = $makeTeam($region);
    $state = accessState();

    expect(fn () => app(UpdateUserTeams::class)->handle($actor, $target, new UserTeamsData([$own->id, $team->id], $own->id)))
        ->toThrow(function (ValidationException $exception): void {
            expect($exception->errors())->toBe(['teams' => ['You can only add people to your own teams. Not allowed: Other team.']]);
        });

    expect(accessState())->toBe($state);
})->with([
    'another branch' => fn (Team $region) => Team::factory()->childOf($region)->create(['name' => 'Other team']),
    'the team above their own' => fn (Team $region) => tap($region)->update(['name' => 'Other team']),
]);

it('lets a non-Owner keep and remove memberships outside their own teams', function () {
    $actor = adminUser();
    $own = Team::factory()->withMembers([$actor])->create();
    $target = User::factory()->create();
    $kept = Team::factory()->withMembers([$target])->create();
    $removed = Team::factory()->create();
    $removed->members()->attach($target->id);

    app(UpdateUserTeams::class)->handle($actor, $target, new UserTeamsData([$own->id, $kept->id], $kept->id));

    expect(array_keys(membershipsOf($target)))->toBe([$own->id, $kept->id]);
});

it('refuses a holder of only platform.team.update', function () {
    $actor = userWithPermissions(['platform.team.update']);
    $target = User::factory()->create();
    $team = Team::factory()->create();
    $state = accessState();

    expect(fn () => app(UpdateUserTeams::class)->handle($actor, $target, new UserTeamsData([$team->id], $team->id)))
        ->toThrow(AuthorizationException::class, 'You do not have permission to do this.');

    expect(accessState())->toBe($state);
});
