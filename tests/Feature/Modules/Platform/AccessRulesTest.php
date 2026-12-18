<?php

use App\Models\User;
use App\Modules\Platform\Actions\ArchiveTeam;
use App\Modules\Platform\Actions\CreateRole;
use App\Modules\Platform\Actions\CreateTeam;
use App\Modules\Platform\Actions\DeleteRole;
use App\Modules\Platform\Actions\MoveTeam;
use App\Modules\Platform\Actions\UpdateRole;
use App\Modules\Platform\Actions\UpdateRolePermissions;
use App\Modules\Platform\Actions\UpdateTeam;
use App\Modules\Platform\Actions\UpdateUserRoles;
use App\Modules\Platform\Actions\UpdateUserTeams;
use App\Modules\Platform\Data\RoleData;
use App\Modules\Platform\Data\TeamData;
use App\Modules\Platform\Data\UserTeamsData;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Models\Team;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/*
 * The rules every access Action shares (DES-0003 amendment 2026-12-14):
 * D1 deactivated actors, D7 the null-actor tripwire, D8 the authorization
 * lock and fresh reads. Each dataset entry prepares its fixture and returns
 * the Action call, so the state can be captured in between.
 */

dataset('access actions', [
    'CreateRole' => fn (): Closure => fn (?User $actor) => app(CreateRole::class)->handle($actor, new RoleData('sales_lead', 'Sales lead')),
    'UpdateRole' => function (): Closure {
        $role = Role::factory()->create();

        return fn (?User $actor) => app(UpdateRole::class)->handle($actor, $role, new RoleData($role->name, 'Renamed'));
    },
    'DeleteRole' => function (): Closure {
        $role = Role::factory()->create();

        return fn (?User $actor) => app(DeleteRole::class)->handle($actor, $role);
    },
    'UpdateRolePermissions' => function (): Closure {
        registerAccessTestPermissions();
        Permission::findOrCreate('testing.report.export');
        $role = Role::factory()->create();

        return fn (?User $actor) => app(UpdateRolePermissions::class)->handle($actor, $role, ['testing.report.export' => true]);
    },
    'UpdateUserRoles' => function (): Closure {
        $role = Role::factory()->create();
        $member = User::factory()->create();

        return fn (?User $actor) => app(UpdateUserRoles::class)->handle($actor, $member, [$role->name]);
    },
    'CreateTeam' => fn (): Closure => fn (?User $actor) => app(CreateTeam::class)->handle($actor, new TeamData('North region', 'region')),
    'UpdateTeam' => function (): Closure {
        $team = Team::factory()->create();

        return fn (?User $actor) => app(UpdateTeam::class)->handle($actor, $team, new TeamData('Renamed', 'team'));
    },
    'MoveTeam' => function (): Closure {
        $team = Team::factory()->create();
        $parent = Team::factory()->create();

        return fn (?User $actor) => app(MoveTeam::class)->handle($actor, $team, $parent);
    },
    'ArchiveTeam' => function (): Closure {
        $team = Team::factory()->create();

        return fn (?User $actor) => app(ArchiveTeam::class)->handle($actor, $team);
    },
    'UpdateUserTeams' => function (): Closure {
        $team = Team::factory()->create();
        $member = User::factory()->create();

        return fn (?User $actor) => app(UpdateUserTeams::class)->handle($actor, $member, new UserTeamsData([$team->id], $team->id));
    },
]);

it('refuses a deactivated actor, Owners included', function (Closure $prepare, Closure $makeActor) {
    $actor = $makeActor();
    User::query()->whereKey($actor->id)->update(['deactivated_at' => now()]);
    $act = $prepare();
    $state = accessState();

    expect(fn () => $act($actor))->toThrow(AuthorizationException::class, 'Your account is deactivated.');

    expect(accessState())->toBe($state);
})->with('access actions')->with([
    'an Admin' => fn (): User => adminUser(),
    'an Owner' => fn (): User => userWithRole(DefaultRole::Owner),
]);

it('treats a null actor while a user is signed in as a bug', function (Closure $prepare) {
    $this->actingAs(adminUser());
    $act = $prepare();
    $state = accessState();

    expect(fn () => $act(null))->toThrow(LogicException::class, 'Pass the signed-in user as the actor.');

    expect(accessState())->toBe($state);
})->with('access actions');

it('takes the authorization lock as the first statement of its transaction', function (Closure $prepare) {
    $owner = userWithRole(DefaultRole::Owner);
    $act = $prepare();
    $log = [];
    Event::listen(TransactionBeginning::class, function () use (&$log): void {
        $log[] = 'begin';
    });
    DB::listen(function (QueryExecuted $query) use (&$log): void {
        $log[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
    });

    $act($owner);

    $firstStatement = $log[array_search('begin', $log, true) + 1];

    expect($firstStatement['sql'])->toStartWith('select "id" from "roles" where "name" = ? and "guard_name" = ?')
        ->and($firstStatement['bindings'])->toBe(['owner', 'web']);
})->with('access actions');

it('re-checks the Action\'s own permission on the database, not spatie\'s cache', function () {
    registerAccessTestPermissions();
    $actorRole = roleWithPermissions(['platform.role.update', 'testing.report.export']);
    $actor = userWithRole($actorRole);
    $role = Role::factory()->create();
    expect($actor->can('platform.role.update'))->toBeTrue();

    DB::table('role_has_permissions')
        ->where('role_id', $actorRole->id)
        ->where('permission_id', Permission::findByName('platform.role.update')->id)
        ->delete();
    $state = accessState();

    expect($actor->can('platform.role.update'))->toBeTrue()
        ->and(fn () => app(UpdateRolePermissions::class)->handle($actor, $role, ['testing.report.export' => true]))
        ->toThrow(AuthorizationException::class, 'You do not have permission to do this.');

    expect(accessState())->toBe($state);
});

it('checks the grants being handed out against the database, not spatie\'s cache', function () {
    registerAccessTestPermissions();
    $actorRole = roleWithPermissions(['platform.role.update', 'testing.report.export']);
    $actor = userWithRole($actorRole);
    $role = Role::factory()->create();
    expect($actor->can('testing.report.export'))->toBeTrue();

    DB::table('role_has_permissions')
        ->where('role_id', $actorRole->id)
        ->where('permission_id', Permission::findByName('testing.report.export')->id)
        ->delete();
    $state = accessState();

    expect($actor->can('testing.report.export'))->toBeTrue()
        ->and(fn () => app(UpdateRolePermissions::class)->handle($actor, $role, ['testing.report.export' => true]))
        ->toThrow(ValidationException::class, 'Not allowed: Export reports.');

    expect(accessState())->toBe($state);
});
