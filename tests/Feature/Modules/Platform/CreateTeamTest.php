<?php

use App\Modules\Platform\Actions\CreateTeam;
use App\Modules\Platform\Actions\RefreshAuthorization;
use App\Modules\Platform\Data\TeamData;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\Queries\TeamTree;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * A chain of teams, each under the previous one, from the root down to the
 * given depth; returns the deepest.
 */
function teamAtDepth(int $depth): Team
{
    $team = Team::factory()->create();

    for ($level = 2; $level <= $depth; $level++) {
        $team = Team::factory()->childOf($team)->create();
    }

    return $team;
}

it('creates a root team and records it', function () {
    $admin = adminUser();

    $team = app(CreateTeam::class)->handle($admin, new TeamData('North region', 'region'));

    expect($team->fresh())
        ->name->toBe('North region')
        ->type->toBe('region')
        ->parent_id->toBeNull()
        ->archived_at->toBeNull();

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.team.created')
        ->actor_id->toBe($admin->id)
        ->subject_type->toBe('platform.team')
        ->subject_id->toBe($team->id)
        ->subject_label->toBe('North region')
        ->diff->toBe(['before' => [], 'after' => ['name' => 'North region', 'type' => 'region', 'parent_id' => null]]);

    expect(app(RefreshAuthorization::class)->version())->toBe(1);
});

it('creates a team under a parent and starts a new tree version', function () {
    $parent = Team::factory()->create();
    $versionBefore = Cache::get(TeamTree::VERSION_KEY);

    $team = app(CreateTeam::class)->handle(null, new TeamData('Leeds branch', 'branch'), $parent);

    expect($team->fresh()->parent_id)->toBe($parent->id)
        ->and(Cache::get(TeamTree::VERSION_KEY))->toBeString()->not->toBe($versionBefore);
});

it('allows a team at the deepest level', function () {
    $parent = teamAtDepth(Team::MAX_DEPTH - 1);

    $team = app(CreateTeam::class)->handle(null, new TeamData('Squad', 'team'), $parent);

    expect($team->fresh()->parent_id)->toBe($parent->id);
});

it('refuses a team deeper than the deepest level', function () {
    $parent = teamAtDepth(Team::MAX_DEPTH);
    $state = accessState();

    expect(fn () => app(CreateTeam::class)->handle(null, new TeamData('Too deep', 'team'), $parent))
        ->toThrow(ValidationException::class, 'Teams can be nested at most 5 levels deep.');

    expect(accessState())->toBe($state);
});

it('refuses a team under an archived team', function () {
    $parent = Team::factory()->archived()->create();
    $state = accessState();

    expect(fn () => app(CreateTeam::class)->handle(null, new TeamData('Leeds branch', 'branch'), $parent))
        ->toThrow(ValidationException::class, 'Teams cannot be added under an archived team.');

    expect(accessState())->toBe($state);
});

it('refuses a name an active sibling uses in any letter case', function (Closure $makeParent) {
    $parent = $makeParent();
    Team::factory()->create(['name' => 'Leeds branch', 'parent_id' => $parent?->id]);
    $state = accessState();

    expect(fn () => app(CreateTeam::class)->handle(null, new TeamData('LEEDS branch', 'branch'), $parent))
        ->toThrow(ValidationException::class, 'Another team under the same parent already uses this name.');

    expect(accessState())->toBe($state);
})->with([
    'at the root' => fn (): ?Team => null,
    'under a parent' => fn (): Team => Team::factory()->create(),
]);

it('accepts a name used under another parent or by an archived sibling', function () {
    $parent = Team::factory()->create();
    Team::factory()->create(['name' => 'Leeds branch']);
    Team::factory()->childOf($parent)->archived()->create(['name' => 'Leeds branch']);

    $team = app(CreateTeam::class)->handle(null, new TeamData('Leeds branch', 'branch'), $parent);

    expect($team->fresh()->parent_id)->toBe($parent->id);
});

it('rejects a missing or too long name or type', function (TeamData $data, string $message) {
    $state = accessState();

    expect(fn () => app(CreateTeam::class)->handle(null, $data))
        ->toThrow(ValidationException::class, $message);

    expect(accessState())->toBe($state);
})->with([
    'empty name' => [new TeamData('', 'team'), 'The name field is required.'],
    'name over 100 characters' => [new TeamData(str_repeat('a', 101), 'team'), 'The name field must not be greater than 100 characters.'],
    'empty type' => [new TeamData('Leeds', ''), 'The type field is required.'],
    'type over 50 characters' => [new TeamData('Leeds', str_repeat('a', 51)), 'The type field must not be greater than 50 characters.'],
]);

it('refuses an actor without platform.team.update', function () {
    $actor = userWithPermissions(['platform.team.view', 'platform.user.update']);
    $state = accessState();

    expect(fn () => app(CreateTeam::class)->handle($actor, new TeamData('North region', 'region')))
        ->toThrow(AuthorizationException::class, 'You do not have permission to do this.');

    expect(accessState())->toBe($state);
});
