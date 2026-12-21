<?php

use App\Models\User;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Team;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The teams page and its endpoints (TASK-0024). The team Action tests cover
 * the tree rules; these prove each route authorises its permission,
 * validates its input, reaches its Action and reports its errors.
 */

it('lists every team with its parent, state and active members by name', function () {
    $region = Team::factory()->create(['name' => 'North', 'type' => 'region']);
    $branch = Team::factory()->create(['name' => 'Leeds', 'type' => 'branch', 'parent_id' => $region->id]);
    $archived = Team::factory()->archived()->create(['name' => 'Old', 'type' => 'branch']);
    $sam = User::factory()->create(['name' => 'Sam Lee']);
    $kim = User::factory()->create(['name' => 'Kim Doe']);
    $branch->members()->attach($sam);
    $branch->members()->attach($kim, ['is_manager' => true]);
    $branch->members()->attach(User::factory()->create(['deactivated_at' => now()]));

    $this->actingAs(userWithPermissions(['platform.team.view']))
        ->get(route('platform.teams.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('platform/admin/teams')
            ->where('teams', [
                ['id' => $branch->id, 'name' => 'Leeds', 'type' => 'branch', 'parentId' => $region->id, 'isArchived' => false, 'memberCount' => 2, 'members' => [
                    ['id' => $kim->id, 'name' => 'Kim Doe', 'isManager' => true],
                    ['id' => $sam->id, 'name' => 'Sam Lee', 'isManager' => false],
                ]],
                ['id' => $region->id, 'name' => 'North', 'type' => 'region', 'parentId' => null, 'isArchived' => false, 'memberCount' => 0, 'members' => []],
                ['id' => $archived->id, 'name' => 'Old', 'type' => 'branch', 'parentId' => null, 'isArchived' => true, 'memberCount' => 0, 'members' => []],
            ])
            ->where('movableTeamIds', [])
            ->where('maxDepth', 5)
            ->where('can', ['update' => false, 'viewUsers' => false]));
});

it('offers to move only the teams the server lets the user move', function (Closure $makeActor, bool $canMoveOthers) {
    $actor = $makeActor();
    $own = Team::factory()->create();
    $subTeam = Team::factory()->childOf($own)->create();
    $other = Team::factory()->create();
    $parent = Team::factory()->create();
    $own->members()->attach($actor);
    $this->actingAs($actor);

    $movable = $this->get(route('platform.teams.index'))->inertiaProps('movableTeamIds');

    expect($movable)->toEqualCanonicalizing($canMoveOthers ? [$own->id, $subTeam->id, $other->id, $parent->id] : [$own->id, $subTeam->id]);
    $this->put(route('platform.teams.move', $subTeam), ['parent_id' => $parent->id])->assertSessionHasNoErrors();
    $move = $this->put(route('platform.teams.move', $other), ['parent_id' => $own->id]);
    $canMoveOthers ? $move->assertSessionHasNoErrors() : $move->assertSessionHasErrors(['team']);
})->with([
    'an Owner' => [fn () => userWithRole(DefaultRole::Owner), true],
    'an Admin' => [fn () => adminUser(), false],
]);

it('refuses the page without platform.team.view with 403', function () {
    $this->actingAs(userWithPermissions(['platform.user.view']))
        ->get(route('platform.teams.index'))
        ->assertForbidden();
});

it('refuses every change without platform.team.update with 403', function () {
    $team = Team::factory()->create(['name' => 'Leeds']);
    $this->actingAs(userWithPermissions(['platform.team.view']));

    $this->post(route('platform.teams.store'), ['name' => 'York', 'type' => 'branch', 'parent_id' => null])->assertForbidden();
    $this->put(route('platform.teams.update', $team), ['name' => 'York', 'type' => 'branch'])->assertForbidden();
    $this->put(route('platform.teams.move', $team), ['parent_id' => null])->assertForbidden();
    $this->delete(route('platform.teams.destroy', $team))->assertForbidden();

    expect(Team::query()->sole())
        ->name->toBe('Leeds')
        ->archived_at->toBeNull();
});

it('creates a team under a parent', function () {
    $region = Team::factory()->create();

    $this->actingAs(userWithPermissions(['platform.team.update']))
        ->from('/admin')
        ->post(route('platform.teams.store'), ['name' => 'Leeds', 'type' => 'branch', 'parent_id' => $region->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/admin')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Leeds created.']);

    expect(Team::query()->where('name', 'Leeds')->sole())
        ->type->toBe('branch')
        ->parent_id->toBe($region->id);
});

it('changes a team\'s name and type', function () {
    $team = Team::factory()->create();

    $this->actingAs(userWithPermissions(['platform.team.update']))
        ->put(route('platform.teams.update', $team), ['name' => 'York', 'type' => 'crew'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'York saved.']);

    expect($team->refresh())->name->toBe('York')->type->toBe('crew');
});

it('moves a team under another one and back to the top', function () {
    $region = Team::factory()->create();
    $actor = userWithPermissions(['platform.team.update']);
    $team = Team::factory()->withMembers([$actor])->create(['name' => 'Leeds']);
    $this->actingAs($actor);

    $this->put(route('platform.teams.move', $team), ['parent_id' => $region->id])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Leeds moved.']);
    expect($team->refresh()->parent_id)->toBe($region->id);

    $this->put(route('platform.teams.move', $team), ['parent_id' => null])->assertSessionHasNoErrors();
    expect($team->refresh()->parent_id)->toBeNull();
});

it('archives a team and keeps its row', function () {
    $team = Team::factory()->create(['name' => 'Leeds']);

    $this->actingAs(userWithPermissions(['platform.team.update']))
        ->delete(route('platform.teams.destroy', $team))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Leeds archived.']);

    expect($team->refresh()->isArchived())->toBeTrue();
});

it('returns the errors of invalid input per field', function () {
    $team = Team::factory()->create();
    $this->actingAs(userWithPermissions(['platform.team.update']));

    $this->post(route('platform.teams.store'), [])->assertSessionHasErrors(['name', 'type', 'parent_id']);
    $this->post(route('platform.teams.store'), ['name' => 'Leeds', 'type' => 'branch', 'parent_id' => 999])->assertSessionHasErrors(['parent_id']);
    $this->put(route('platform.teams.update', $team), [])->assertSessionHasErrors(['name', 'type']);
    $this->put(route('platform.teams.move', $team), [])->assertSessionHasErrors(['parent_id']);

    expect(Team::query()->count())->toBe(1);
});

it('returns the errors of the tree rules', function () {
    $actor = userWithPermissions(['platform.team.update']);
    $region = Team::factory()->withMembers([$actor])->create();
    $branch = Team::factory()->create(['name' => 'Leeds', 'parent_id' => $region->id]);
    $this->actingAs($actor);

    $this->post(route('platform.teams.store'), ['name' => 'leeds', 'type' => 'branch', 'parent_id' => $region->id])
        ->assertSessionHasErrors(['name' => 'Another team under the same parent already uses this name.']);
    $this->put(route('platform.teams.move', $region), ['parent_id' => $branch->id])->assertSessionHasErrors(['parent_id']);
    $this->delete(route('platform.teams.destroy', $region))->assertSessionHasErrors(['team']);

    expect($region->refresh())->parent_id->toBeNull()->archived_at->toBeNull();
});
