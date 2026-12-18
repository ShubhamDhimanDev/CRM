<?php

use App\Models\User;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Platform\Models\Team;
use Tests\Feature\Modules\Platform\Fixtures\Visibility\VisibleRecord;

beforeEach(function () {
    registerAccessTestPermissions();
    VisibleRecord::createTable();
});

it('gives the widest scope the user holds across their roles', function (array $grantsPerRole, ?VisibilityScope $expected) {
    $user = User::factory()->create();

    foreach ($grantsPerRole as $grants) {
        $user->assignRole(roleWithPermissions($grants));
    }

    expect(app(RecordVisibility::class)->scopeFor($user, 'testing.deal.view'))->toBe($expected);
})->with([
    'no grant' => [[['testing.report.export']], null],
    'own' => [[['testing.deal.view.own']], VisibilityScope::Own],
    'own and team on one role' => [[['testing.deal.view.own', 'testing.deal.view.team']], VisibilityScope::Team],
    'own and team on two roles' => [[['testing.deal.view.own'], ['testing.deal.view.team']], VisibilityScope::Team],
    'team and all on two roles' => [[['testing.deal.view.all'], ['testing.deal.view.team']], VisibilityScope::All],
]);

it('gives the active Owner every record', function () {
    $owner = userWithRole(DefaultRole::Owner);

    expect(app(RecordVisibility::class)->scopeFor($owner, 'testing.deal.view'))->toBe(VisibilityScope::All);
});

it('gives a deactivated account no records, Owners included', function (Closure $makeUser) {
    $user = $makeUser();
    $user->forceFill(['deactivated_at' => now()])->save();

    expect(app(RecordVisibility::class)->scopeFor($user, 'testing.deal.view'))->toBeNull();
})->with([
    'an Owner' => fn (): User => userWithRole(DefaultRole::Owner),
    'a user with all scope' => fn (): User => userWithPermissions(['testing.deal.view.all']),
]);

it('gives no records of a switched-off module, Owners included', function () {
    registerFixtureModules();
    app(PermissionRegistry::class)->register(
        new PermissionDefinition('insights.report.view', 'View reports', 'See reports.', 'Reports', scoped: true),
    );
    $owner = userWithRole(DefaultRole::Owner);

    expect(app(RecordVisibility::class)->scopeFor($owner, 'insights.report.view'))->toBeNull();
});

it('rejects an ability that is not a registered scoped permission', function (string $permission) {
    $user = User::factory()->create();

    expect(fn () => app(RecordVisibility::class)->scopeFor($user, $permission))
        ->toThrow(InvalidArgumentException::class, "[{$permission}] is not a registered scoped permission");
})->with([
    'unregistered' => 'testing.deal.archive',
    'unscoped' => 'testing.report.export',
    'with a scope suffix' => 'testing.deal.view.own',
]);

it('lets an own user reach records through any owner column', function () {
    $user = userWithPermissions(['testing.deal.view.own']);
    $other = User::factory()->create();
    $team = Team::factory()->withMembers([$user])->create();
    $visibility = app(RecordVisibility::class);

    expect($visibility->allows($user, 'testing.deal.view', VisibleRecord::query()->create(['owner_id' => $user->id])))->toBeTrue()
        ->and($visibility->allows($user, 'testing.deal.view', VisibleRecord::query()->create(['owner_id' => $other->id, 'assigned_to_id' => $user->id])))->toBeTrue()
        ->and($visibility->allows($user, 'testing.deal.view', VisibleRecord::query()->create(['owner_id' => $other->id, 'team_id' => $team->id])))->toBeFalse();
});

it('lets a team user reach records of their teams and every descendant, not of parents or siblings', function () {
    $user = userWithPermissions(['testing.deal.view.team']);
    $owner = User::factory()->create();
    $region = Team::factory()->create();
    $branch = Team::factory()->childOf($region)->withMembers([$user])->create();
    $team = Team::factory()->childOf($branch)->create();
    $squad = Team::factory()->childOf($team)->create();
    $siblingBranch = Team::factory()->childOf($region)->create();
    $visibility = app(RecordVisibility::class);

    $reaches = fn (Team $recordTeam): bool => $visibility->allows($user, 'testing.deal.view', VisibleRecord::query()->create(['owner_id' => $owner->id, 'team_id' => $recordTeam->id]));

    expect($reaches($branch))->toBeTrue()
        ->and($reaches($team))->toBeTrue()
        ->and($reaches($squad))->toBeTrue()
        ->and($reaches($region))->toBeFalse()
        ->and($reaches($siblingBranch))->toBeFalse()
        ->and($visibility->allows($user, 'testing.deal.view', VisibleRecord::query()->create(['owner_id' => $user->id])))->toBeTrue();
});

it('lets an all user reach every record and a user without a grant none', function () {
    $owner = User::factory()->create();
    $record = VisibleRecord::query()->create(['owner_id' => $owner->id, 'team_id' => Team::factory()->create()->id]);
    $visibility = app(RecordVisibility::class);

    expect($visibility->allows(userWithPermissions(['testing.deal.view.all']), 'testing.deal.view', $record))->toBeTrue()
        ->and($visibility->allows(userWithPermissions(['testing.report.export']), 'testing.deal.view', $record))->toBeFalse()
        ->and($visibility->allows(User::factory()->create(), 'testing.deal.view', VisibleRecord::query()->create(['owner_id' => null])))->toBeFalse();
});

it('counts archived teams and their descendants as visible teams', function () {
    $user = User::factory()->create();
    $archived = Team::factory()->withMembers([$user])->create();
    $child = Team::factory()->childOf($archived)->archived()->create();
    $archived->forceFill(['archived_at' => now()])->save();
    Team::factory()->create();

    expect(app(RecordVisibility::class)->visibleTeamIds($user))->toBe([$archived->id, $child->id]);
});

it('gives a user without teams no visible teams', function () {
    Team::factory()->create();

    expect(app(RecordVisibility::class)->visibleTeamIds(User::factory()->create()))->toBe([]);
});
