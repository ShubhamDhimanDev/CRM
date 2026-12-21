<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\DeactivateUser;
use App\Modules\Platform\Actions\ReactivateUser;
use App\Modules\Platform\Actions\UpdateUserRoles;
use App\Modules\Platform\Actions\UpdateUserTeams;
use App\Modules\Platform\Http\Requests\Admin\UpdateUserRolesRequest;
use App\Modules\Platform\Http\Requests\Admin\UpdateUserTeamsRequest;
use App\Modules\Platform\Policies\AccessRules;
use App\Modules\Platform\Queries\TeamList;
use App\Modules\Platform\Queries\TeamTree;
use App\Modules\Platform\Queries\UserDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The users page (TASK-0024) and the changes to a user's access on it
 * (DES-0003 "Users and invitations"): roles, teams, deactivation and
 * reactivation. The routes authorise `platform.user.view` for the page and
 * `platform.user.update` for the changes; the Actions apply the
 * delegation limits and the last-Owner guard on fresh data. Each returns to
 * the previous page with a toast, or with the errors under the field.
 */
class UserController extends Controller
{
    /**
     * Lists the users, and the open invitations for those who may invite.
     */
    public function index(Request $request, UserDirectory $directory, TeamList $teams, AccessRules $accessRules): Response
    {
        $actor = $this->actor($request);
        $grants = $accessRules->advisoryGrants($actor);
        $canUpdate = $actor->can('platform.user.update');
        $canInvite = $actor->can('platform.user.invite');

        $search = $request->string('search', '', strict: true)->toString();
        $search = mb_check_encoding($search, 'UTF-8') ? Str::limit(trim($search), 100, '') : '';
        $status = in_array($request->query('status'), ['active', 'deactivated'], true) ? $request->query('status') : null;
        $teamId = $request->integer('team') ?: null;

        $roles = $accessRules->rolesFor($grants);
        $teamList = $teams->all();
        $activeTeamIds = array_column(array_filter($teamList, fn (array $team): bool => ! $team['isArchived']), 'id');
        $joinableTeamIds = $grants->isOwner
            ? $activeTeamIds
            : array_values(array_intersect($activeTeamIds, TeamTree::freshVisibleTeamIds($actor->id)));

        return Inertia::render('platform/admin/users', [
            'users' => $directory->users(
                $actor,
                $canUpdate ? $grants : null,
                $search,
                $status === null ? null : $status === 'active',
                $teamId,
            ),
            'filters' => ['search' => $search, 'status' => $status, 'team' => $teamId],
            'invitations' => $canInvite ? $directory->openInvitations($grants, $roles, $joinableTeamIds) : null,
            'roles' => $canUpdate || $canInvite
                ? array_values(array_filter($roles, fn (array $role): bool => $role['assignable']))
                : [],
            'teams' => $teamList,
            'joinableTeamIds' => $joinableTeamIds,
            'can' => ['invite' => $canInvite, 'addToAnyTeam' => $grants->isOwner, 'update' => $canUpdate],
        ]);
    }

    public function updateRoles(UpdateUserRolesRequest $request, User $user, UpdateUserRoles $updateUserRoles): RedirectResponse
    {
        $updateUserRoles->handle($this->actor($request), $user, $request->roleNames());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Roles of :name saved.', ['name' => $user->name])]);

        return back();
    }

    public function updateTeams(UpdateUserTeamsRequest $request, User $user, UpdateUserTeams $updateUserTeams): RedirectResponse
    {
        $updateUserTeams->handle($this->actor($request), $user, $request->toData());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Teams of :name saved.', ['name' => $user->name])]);

        return back();
    }

    public function deactivate(Request $request, User $user, DeactivateUser $deactivateUser): RedirectResponse
    {
        $deactivateUser->handle($this->actor($request), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name deactivated.', ['name' => $user->name])]);

        return back();
    }

    public function reactivate(Request $request, User $user, ReactivateUser $reactivateUser): RedirectResponse
    {
        $reactivateUser->handle($this->actor($request), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name reactivated.', ['name' => $user->name])]);

        return back();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
