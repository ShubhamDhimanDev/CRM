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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Changes a user's access (DES-0003 "Users and invitations"): roles,
 * teams, deactivation and reactivation, for the users admin (TASK-0024).
 * The routes authorise `platform.user.update`; the Actions apply the
 * delegation limits and the last-Owner guard on fresh data. Each returns to
 * the previous page with a toast, or with the errors under the field.
 */
class UserController extends Controller
{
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
