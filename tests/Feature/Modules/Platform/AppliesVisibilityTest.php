<?php

use App\Models\User;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Team;
use Tests\Feature\Modules\Platform\Fixtures\Visibility\VisibleRecord;

beforeEach(function () {
    registerAccessTestPermissions();
    VisibleRecord::createTable();
});

/**
 * Creates a scoped record owned by the user in the team.
 */
function visibleRecordFor(User $owner, Team $team): VisibleRecord
{
    return VisibleRecord::query()->create(['owner_id' => $owner->id, 'team_id' => $team->id]);
}

/**
 * @return list<int>
 */
function visibleRecordIds(User $user): array
{
    return VisibleRecord::query()->visibleTo($user, 'testing.deal.view')->orderBy('id')->pluck('id')->all();
}

it('hides another user\'s records from an own user', function () {
    assertOwnScopeHidesOtherUsersRecords('testing.deal.view', visibleRecordFor(...));
});

it('hides another team\'s records from a team user', function () {
    assertTeamScopeHidesOtherTeamsRecords('testing.deal.view', visibleRecordFor(...));
});

it('matches any owner column for an own user', function () {
    $user = userWithPermissions(['testing.deal.view.own']);
    $other = User::factory()->create();
    $owned = VisibleRecord::query()->create(['owner_id' => $user->id]);
    $assigned = VisibleRecord::query()->create(['owner_id' => $other->id, 'assigned_to_id' => $user->id]);
    VisibleRecord::query()->create(['owner_id' => $other->id]);

    expect(visibleRecordIds($user))->toBe([$owned->id, $assigned->id]);
});

it('shows a team user their own records outside their teams', function () {
    $user = userWithPermissions(['testing.deal.view.team']);
    $own = VisibleRecord::query()->create(['owner_id' => $user->id, 'team_id' => Team::factory()->create()->id]);
    VisibleRecord::query()->create(['owner_id' => User::factory()->create()->id]);

    expect(visibleRecordIds($user))->toBe([$own->id]);
});

it('shows every record to an all user and to the Owner', function (Closure $makeUser) {
    $owner = User::factory()->create();
    $records = [
        VisibleRecord::query()->create(['owner_id' => $owner->id, 'team_id' => Team::factory()->create()->id]),
        VisibleRecord::query()->create(['owner_id' => null, 'team_id' => null]),
    ];

    expect(visibleRecordIds($makeUser()))->toBe(array_map(fn (VisibleRecord $record): int => $record->id, $records));
})->with([
    'all scope' => fn (): User => userWithPermissions(['testing.deal.view.all']),
    'the Owner' => fn (): User => userWithRole(DefaultRole::Owner),
]);

it('shows no records to a user without a grant, even their own', function () {
    $user = userWithPermissions(['testing.report.export']);
    $team = Team::factory()->withMembers([$user])->create();
    visibleRecordFor($user, $team);

    expect(visibleRecordIds($user))->toBe([]);
});

it('is a local scope only', function () {
    $user = userWithPermissions(['testing.deal.view.own']);
    VisibleRecord::query()->create(['owner_id' => User::factory()->create()->id]);

    expect(VisibleRecord::query()->count())->toBe(1)
        ->and(VisibleRecord::query()->visibleTo($user, 'testing.deal.view')->count())->toBe(0);
});

it('keeps the visibility constraint when combined with other conditions', function () {
    $user = userWithPermissions(['testing.deal.view.own']);
    $other = User::factory()->create();
    VisibleRecord::query()->create(['owner_id' => $other->id, 'assigned_to_id' => $other->id]);

    $found = VisibleRecord::query()
        ->where('assigned_to_id', $other->id)
        ->orWhere('owner_id', $other->id)
        ->visibleTo($user, 'testing.deal.view')
        ->count();

    expect($found)->toBe(0);
});
