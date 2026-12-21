<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\ArchiveTeam;
use App\Modules\Platform\Actions\CreateTeam;
use App\Modules\Platform\Actions\MoveTeam;
use App\Modules\Platform\Actions\UpdateTeam;
use App\Modules\Platform\Http\Requests\Admin\MoveTeamRequest;
use App\Modules\Platform\Http\Requests\Admin\StoreTeamRequest;
use App\Modules\Platform\Http\Requests\Admin\UpdateTeamRequest;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\Policies\AccessRules;
use App\Modules\Platform\Queries\TeamList;
use App\Modules\Platform\Queries\TeamTree;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The teams page (DES-0003 "Teams and users", TASK-0024): the team tree,
 * and creating, renaming, moving and archiving teams. The routes authorise
 * `platform.team.view` and `platform.team.update`; the Actions check the
 * tree rules on fresh data. It names each team's active members; they are
 * changed on the users page.
 */
class TeamController extends Controller
{
    public function index(Request $request, TeamList $teams, AccessRules $accessRules): Response
    {
        $user = $this->actor($request);
        $canUpdate = $user->can('platform.team.update');
        $teamList = $teams->withMembers();

        return Inertia::render('platform/admin/teams', [
            'teams' => $teamList,
            'movableTeamIds' => match (true) {
                ! $canUpdate => [],
                $accessRules->advisoryGrants($user)->isOwner => array_column($teamList, 'id'),
                default => TeamTree::freshVisibleTeamIds($user->id),
            },
            'maxDepth' => Team::MAX_DEPTH,
            'can' => [
                'update' => $canUpdate,
                'viewUsers' => $user->can('platform.user.view'),
            ],
        ]);
    }

    public function store(StoreTeamRequest $request, CreateTeam $createTeam): RedirectResponse
    {
        $team = $createTeam->handle($this->actor($request), $request->toData(), $request->parentTeam());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':team created.', ['team' => $team->name])]);

        return back();
    }

    public function update(UpdateTeamRequest $request, Team $team, UpdateTeam $updateTeam): RedirectResponse
    {
        $team = $updateTeam->handle($this->actor($request), $team, $request->toData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':team saved.', ['team' => $team->name])]);

        return back();
    }

    public function move(MoveTeamRequest $request, Team $team, MoveTeam $moveTeam): RedirectResponse
    {
        $team = $moveTeam->handle($this->actor($request), $team, $request->parentTeam());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':team moved.', ['team' => $team->name])]);

        return back();
    }

    /**
     * Teams are archived, never deleted (DES-0003 A6).
     */
    public function destroy(Request $request, Team $team, ArchiveTeam $archiveTeam): RedirectResponse
    {
        $archiveTeam->handle($this->actor($request), $team);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':team archived.', ['team' => $team->name])]);

        return back();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
