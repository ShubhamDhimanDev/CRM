<?php

use App\Modules\Platform\Actions\MoveTeam;
use App\Modules\Platform\Actions\RefreshAuthorization;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\Queries\TeamTree;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

it('moves a team with its sub-teams under another parent and records the move', function () {
    $admin = adminUser();
    $oldParent = Team::factory()->create();
    $newParent = Team::factory()->create();
    $team = Team::factory()->childOf($oldParent)->withMembers([$admin])->create();
    $subTeam = Team::factory()->childOf($team)->create();
    $versionBefore = Cache::get(TeamTree::VERSION_KEY);

    app(MoveTeam::class)->handle($admin, $team, $newParent);

    expect($team->fresh()->parent_id)->toBe($newParent->id)
        ->and($subTeam->fresh()->parent_id)->toBe($team->id);

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.team.moved')
        ->actor_id->toBe($admin->id)
        ->subject_id->toBe($team->id)
        ->diff->toBe(['before' => ['parent_id' => $oldParent->id], 'after' => ['parent_id' => $newParent->id]]);

    expect(Cache::get(TeamTree::VERSION_KEY))->toBeString()->not->toBe($versionBefore)
        ->and(app(RefreshAuthorization::class)->version())->toBe(1);
});

it('moves a team to the root', function () {
    $team = Team::factory()->childOf(Team::factory()->create())->create();

    app(MoveTeam::class)->handle(null, $team, null);

    expect($team->fresh()->parent_id)->toBeNull();
});

it('records nothing when the parent does not change', function () {
    $parent = Team::factory()->create();
    $team = Team::factory()->childOf($parent)->create();

    app(MoveTeam::class)->handle(null, $team, $parent);

    expect(AuditLog::query()->exists())->toBeFalse();
});

it('refuses to move a team under itself or one of its sub-teams', function (Closure $pickParent) {
    $team = Team::factory()->create();
    $child = Team::factory()->childOf($team)->create();
    $grandchild = Team::factory()->childOf($child)->create();
    $parent = $pickParent($team, $grandchild);
    $state = accessState();

    expect(fn () => app(MoveTeam::class)->handle(null, $team, $parent))
        ->toThrow(ValidationException::class, 'A team cannot be moved under itself or one of its sub-teams.');

    expect(accessState())->toBe($state);
})->with([
    'itself' => fn (Team $team, Team $grandchild): Team => $team,
    'a descendant' => fn (Team $team, Team $grandchild): Team => $grandchild,
]);

it('refuses a move that puts a sub-team deeper than the deepest level', function () {
    $team = Team::factory()->create();
    $deepest = Team::factory()->childOf(Team::factory()->childOf($team)->create())->create();
    $parent = Team::factory()->childOf(Team::factory()->childOf(Team::factory()->create())->create())->create();
    $state = accessState();

    expect(fn () => app(MoveTeam::class)->handle(null, $team, $parent))
        ->toThrow(ValidationException::class, 'Teams can be nested at most 5 levels deep.');

    expect(accessState())->toBe($state)
        ->and($deepest->fresh()->parent_id)->not->toBeNull();
});

it('allows a move that puts the deepest sub-team at the deepest level', function () {
    $team = Team::factory()->create();
    Team::factory()->childOf(Team::factory()->childOf($team)->create())->create();
    $parent = Team::factory()->childOf(Team::factory()->create())->create();

    app(MoveTeam::class)->handle(null, $team, $parent);

    expect($team->fresh()->parent_id)->toBe($parent->id);
});

it('refuses to move a team under an archived team', function () {
    $team = Team::factory()->create();
    $parent = Team::factory()->archived()->create();
    $state = accessState();

    expect(fn () => app(MoveTeam::class)->handle(null, $team, $parent))
        ->toThrow(ValidationException::class, 'Teams cannot be added under an archived team.');

    expect(accessState())->toBe($state);
});

it('refuses to move an archived team', function () {
    $team = Team::factory()->archived()->create();
    $parent = Team::factory()->create();
    $state = accessState();

    expect(fn () => app(MoveTeam::class)->handle(null, $team, $parent))
        ->toThrow(ValidationException::class, 'Archived teams cannot be changed.');

    expect(accessState())->toBe($state);
});

it('refuses a move next to an active sibling with the same name', function () {
    $parent = Team::factory()->create();
    Team::factory()->childOf($parent)->create(['name' => 'Leeds']);
    $team = Team::factory()->create(['name' => 'leeds']);
    $state = accessState();

    expect(fn () => app(MoveTeam::class)->handle(null, $team, $parent))
        ->toThrow(ValidationException::class, 'Another team under the same parent already uses this name.');

    expect(accessState())->toBe($state);
});

it('refuses a non-Owner who moves a team outside their own teams (D9)', function (Closure $makeTeam) {
    $actor = adminUser();
    $region = Team::factory()->create();
    $own = Team::factory()->childOf($region)->withMembers([$actor])->create();
    [$team, $parent] = $makeTeam($own, $region);
    $state = accessState();

    expect(fn () => app(MoveTeam::class)->handle($actor, $team, $parent))
        ->toThrow(function (ValidationException $exception): void {
            expect($exception->errors())->toBe(['team' => ['You can only move your own teams and the teams under them.']]);
        });

    expect(accessState())->toBe($state);
})->with([
    'another team under their own' => fn (Team $own, Team $region): array => [Team::factory()->create(), $own],
    'the team above their own' => fn (Team $own, Team $region): array => [$region, Team::factory()->create()],
]);

it('lets a non-Owner move a sub-team of their own team', function () {
    $actor = adminUser();
    $own = Team::factory()->withMembers([$actor])->create();
    $subTeam = Team::factory()->childOf($own)->create();

    app(MoveTeam::class)->handle($actor, $subTeam, null);

    expect($subTeam->fresh()->parent_id)->toBeNull();
});

it('lets an Owner move any team', function () {
    $team = Team::factory()->create();
    $parent = Team::factory()->create();

    app(MoveTeam::class)->handle(userWithRole(DefaultRole::Owner), $team, $parent);

    expect($team->fresh()->parent_id)->toBe($parent->id);
});

it('refuses an actor without platform.team.update', function () {
    $actor = userWithPermissions(['platform.team.view']);
    $team = Team::factory()->create();
    $parent = Team::factory()->create();
    $state = accessState();

    expect(fn () => app(MoveTeam::class)->handle($actor, $team, $parent))
        ->toThrow(AuthorizationException::class, 'You do not have permission to do this.');

    expect(accessState())->toBe($state);
});
