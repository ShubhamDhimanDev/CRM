<?php

use App\Models\User;
use App\Modules\Platform\Actions\ArchiveTeam;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\Queries\TeamTree;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

it('archives a team, keeps its members and records it', function () {
    $this->freezeSecond();
    $admin = adminUser();
    $member = User::factory()->create();
    $team = Team::factory()->withMembers([$member])->create();
    $versionBefore = Cache::get(TeamTree::VERSION_KEY);

    app(ArchiveTeam::class)->handle($admin, $team);

    expect($team->fresh()->archived_at?->toJSON())->toBe(now()->toJSON())
        ->and($team->members()->pluck('users.id')->all())->toBe([$member->id])
        ->and($member->fresh()->primary_team_id)->toBe($team->id);

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.team.archived')
        ->actor_id->toBe($admin->id)
        ->subject_id->toBe($team->id)
        ->diff->toBe(['before' => ['archived_at' => null], 'after' => ['archived_at' => now()->toJSON()]]);

    expect(Cache::get(TeamTree::VERSION_KEY))->toBeString()->not->toBe($versionBefore);
});

it('never deletes the team row', function () {
    $team = Team::factory()->create();

    app(ArchiveTeam::class)->handle(null, $team);

    expect(Team::query()->whereKey($team->id)->exists())->toBeTrue();
});

it('records nothing for a team that is already archived', function () {
    $team = Team::factory()->archived()->create();

    app(ArchiveTeam::class)->handle(null, $team);

    expect(AuditLog::query()->exists())->toBeFalse();
});

it('refuses to archive a team with active sub-teams', function () {
    $team = Team::factory()->create(['name' => 'North']);
    Team::factory()->childOf($team)->create();
    $state = accessState();

    expect(fn () => app(ArchiveTeam::class)->handle(null, $team))
        ->toThrow(ValidationException::class, 'Archive or move the sub-teams of North first.');

    expect(accessState())->toBe($state);
});

it('archives a team whose sub-teams are all archived', function () {
    $team = Team::factory()->create();
    Team::factory()->childOf($team)->archived()->create();

    app(ArchiveTeam::class)->handle(null, $team);

    expect($team->fresh()->isArchived())->toBeTrue();
});

it('refuses an actor without platform.team.update', function () {
    $actor = userWithPermissions(['platform.team.view']);
    $team = Team::factory()->create();
    $state = accessState();

    expect(fn () => app(ArchiveTeam::class)->handle($actor, $team))
        ->toThrow(AuthorizationException::class, 'You do not have permission to do this.');

    expect(accessState())->toBe($state);
});
