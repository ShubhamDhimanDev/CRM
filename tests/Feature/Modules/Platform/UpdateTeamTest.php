<?php

use App\Modules\Platform\Actions\UpdateTeam;
use App\Modules\Platform\Data\TeamData;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Team;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

it('renames a team and records only the changed fields', function () {
    $admin = adminUser();
    $team = Team::factory()->ofType('branch')->create(['name' => 'Leeds']);

    app(UpdateTeam::class)->handle($admin, $team, new TeamData('Leeds central', 'branch'));

    expect($team->fresh())
        ->name->toBe('Leeds central')
        ->type->toBe('branch');

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.team.updated')
        ->actor_id->toBe($admin->id)
        ->subject_id->toBe($team->id)
        ->diff->toBe(['before' => ['name' => 'Leeds'], 'after' => ['name' => 'Leeds central']]);
});

it('records nothing when nothing changes', function () {
    $team = Team::factory()->ofType('branch')->create(['name' => 'Leeds']);

    app(UpdateTeam::class)->handle(null, $team, new TeamData('Leeds', 'branch'));

    expect(AuditLog::query()->exists())->toBeFalse();
});

it('refuses a name an active sibling uses in any letter case', function () {
    $parent = Team::factory()->create();
    Team::factory()->childOf($parent)->create(['name' => 'Leeds']);
    $team = Team::factory()->childOf($parent)->create(['name' => 'York']);
    $state = accessState();

    expect(fn () => app(UpdateTeam::class)->handle(null, $team, new TeamData('LEEDS', 'team')))
        ->toThrow(ValidationException::class, 'Another team under the same parent already uses this name.');

    expect(accessState())->toBe($state);
});

it('refuses to change an archived team', function () {
    $team = Team::factory()->archived()->create(['name' => 'Leeds']);
    $state = accessState();

    expect(fn () => app(UpdateTeam::class)->handle(null, $team, new TeamData('Leeds central', 'team')))
        ->toThrow(ValidationException::class, 'Archived teams cannot be changed.');

    expect(accessState())->toBe($state);
});

it('refuses an actor without platform.team.update', function () {
    $actor = userWithPermissions(['platform.team.view']);
    $team = Team::factory()->create(['name' => 'Leeds']);
    $state = accessState();

    expect(fn () => app(UpdateTeam::class)->handle($actor, $team, new TeamData('Leeds central', 'team')))
        ->toThrow(AuthorizationException::class, 'You do not have permission to do this.');

    expect(accessState())->toBe($state);
});
