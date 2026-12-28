<?php

use App\Models\User;
use App\Modules\Platform\Actions\ArchiveTeam;
use App\Modules\Platform\Actions\CreateTeam;
use App\Modules\Platform\Actions\MoveTeam;
use App\Modules\Platform\Actions\UpdateUserTeams;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Platform\Data\TeamData;
use App\Modules\Platform\Data\UserTeamsData;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\Queries\TeamTree;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * The user's visible team ids as a new request sees them: the memoised
 * values of the current request are dropped, the shared cache is kept.
 *
 * @return list<int>
 */
function visibleTeamIdsInNewRequest(User $user): array
{
    app()->forgetScopedInstances();

    return app(RecordVisibility::class)->visibleTeamIds($user);
}

it('caches the visible team ids of each user across requests', function () {
    $user = User::factory()->create();
    $team = Team::factory()->withMembers([$user])->create();
    $other = Team::factory()->create();

    expect(visibleTeamIdsInNewRequest($user))->toBe([$team->id]);

    DB::table('team_user')->insert(['team_id' => $other->id, 'user_id' => $user->id, 'is_manager' => false]);
    Team::factory()->childOf($team)->create();

    expect(visibleTeamIdsInNewRequest($user))->toBe([$team->id]);
});

it('forgets the cached ids of a user whose memberships change', function () {
    $user = User::factory()->create();
    $colleague = User::factory()->create();
    $team = Team::factory()->withMembers([$user, $colleague])->create();
    $other = Team::factory()->create();
    visibleTeamIdsInNewRequest($user);
    visibleTeamIdsInNewRequest($colleague);

    app(UpdateUserTeams::class)->handle(null, $user, new UserTeamsData([$team->id, $other->id], $team->id));

    expect(app(RecordVisibility::class)->visibleTeamIds($user))->toBe([$team->id, $other->id])
        ->and(visibleTeamIdsInNewRequest($user))->toBe([$team->id, $other->id])
        ->and(visibleTeamIdsInNewRequest($colleague))->toBe([$team->id]);
});

it('replaces every cached id when the tree changes', function (Closure $changeTree) {
    $user = User::factory()->create();
    $team = Team::factory()->withMembers([$user])->create();
    $elsewhere = Team::factory()->create();
    visibleTeamIdsInNewRequest($user);

    $added = $changeTree($team, $elsewhere);

    expect(app(RecordVisibility::class)->visibleTeamIds($user))->toBe([$team->id, $added->id])
        ->and(visibleTeamIdsInNewRequest($user))->toBe([$team->id, $added->id]);
})->with([
    'a team is created' => fn (Team $team, Team $elsewhere): Team => app(CreateTeam::class)->handle(null, new TeamData('Squad', 'team'), $team),
    'a team is moved' => fn (Team $team, Team $elsewhere): Team => app(MoveTeam::class)->handle(null, $elsewhere, $team),
]);

it('starts a new tree version when a team is archived', function () {
    $user = User::factory()->create();
    $team = Team::factory()->withMembers([$user])->create();
    $child = Team::factory()->childOf($team)->create();
    visibleTeamIdsInNewRequest($user);
    $grandchild = Team::factory()->childOf($child)->archived()->create();

    app(ArchiveTeam::class)->handle(null, $child);

    expect(visibleTeamIdsInNewRequest($user))->toBe([$team->id, $child->id, $grandchild->id]);
});

it('keeps the cache when a refused change rolls back', function () {
    $user = User::factory()->create();
    $team = Team::factory()->withMembers([$user])->create();
    visibleTeamIdsInNewRequest($user);
    DB::table('team_user')->insert(['team_id' => Team::factory()->create()->id, 'user_id' => $user->id, 'is_manager' => false]);

    rescue(fn () => app(UpdateUserTeams::class)->handle(null, $user, new UserTeamsData([$team->id], 999999)), report: false);

    expect(visibleTeamIdsInNewRequest($user))->toBe([$team->id]);
});

it('does not keep ids read before a membership change committed', function () {
    $user = User::factory()->create();
    $team = Team::factory()->withMembers([$user])->create();
    $changedMeanwhile = false;
    DB::listen(function (QueryExecuted $query) use (&$changedMeanwhile, $user): void {
        if ($changedMeanwhile || ! str_starts_with($query->sql, sqlInDialect('select "team_id" from "team_user"'))) {
            return;
        }

        $changedMeanwhile = true;
        app(UpdateUserTeams::class)->handle(null, $user, new UserTeamsData([], null));
    });

    $racingRead = (new TeamTree(app('cache.store')))->visibleTeamIds($user->id);
    $nextRequest = visibleTeamIdsInNewRequest($user);

    expect($changedMeanwhile)->toBeTrue()
        ->and($racingRead)->toBe([$team->id])
        ->and($nextRequest)->toBe([]);
});
