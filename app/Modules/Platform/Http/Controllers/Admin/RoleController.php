<?php

namespace App\Modules\Platform\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\CreateRole;
use App\Modules\Platform\Actions\DeleteRole;
use App\Modules\Platform\Actions\SetRoleTwoFactor;
use App\Modules\Platform\Actions\UpdateRole;
use App\Modules\Platform\Actions\UpdateRolePermissions;
use App\Modules\Platform\Data\RoleData;
use App\Modules\Platform\Http\Requests\Admin\RoleDetailsRequest;
use App\Modules\Platform\Http\Requests\Admin\UpdateRolePermissionsRequest;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Policies\AccessRules;
use App\Modules\Platform\Queries\RoleMatrix;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The roles page (DES-0003 "Roles", TASK-0023): the roles, their details and
 * the permission matrix. The routes authorise `platform.role.view` and
 * `platform.role.update`; the Actions apply the delegation limits on fresh
 * data.
 */
class RoleController extends Controller
{
    public function index(Request $request, RoleMatrix $matrix, AccessRules $accessRules): Response
    {
        $actor = $this->actor($request);
        $canUpdate = $actor->can('platform.role.update');
        $grants = $canUpdate ? $accessRules->advisoryGrants($actor) : null;

        return Inertia::render('platform/admin/roles', [
            'roles' => $matrix->roles($grants),
            'permissionModules' => $matrix->modules($grants),
            'can' => ['update' => $canUpdate],
        ]);
    }

    /**
     * The key is made from the label: it never changes and nobody types it.
     */
    public function store(RoleDetailsRequest $request, RoleMatrix $matrix, CreateRole $createRole): RedirectResponse
    {
        $label = $request->label();
        $role = $createRole->handle($this->actor($request), new RoleData($matrix->freeKeyFor($label), $label, $request->description()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':role created. Now choose what it may do.', ['role' => $role->label])]);

        return back();
    }

    public function update(RoleDetailsRequest $request, Role $role, UpdateRole $updateRole): RedirectResponse
    {
        $role = $updateRole->handle($this->actor($request), $role, new RoleData($role->name, $request->label(), $request->description()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':role saved.', ['role' => $role->label])]);

        return back();
    }

    public function updatePermissions(UpdateRolePermissionsRequest $request, Role $role, UpdateRolePermissions $updateRolePermissions): RedirectResponse
    {
        $updateRolePermissions->handle($this->actor($request), $role, $request->grants());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permissions of :role saved.', ['role' => $role->label])]);

        return back();
    }

    public function updateTwoFactor(Request $request, Role $role, SetRoleTwoFactor $setRoleTwoFactor): RedirectResponse
    {
        $request->validate(['is_required' => ['required', 'boolean']]);
        $role = $setRoleTwoFactor->handle($this->actor($request), $role, $request->boolean('is_required'));

        Inertia::flash('toast', ['type' => 'success', 'message' => $role->requires_two_factor
            ? __(':role now requires two-factor login.', ['role' => $role->label])
            : __(':role no longer requires two-factor login.', ['role' => $role->label])]);

        return back();
    }

    public function destroy(Request $request, Role $role, DeleteRole $deleteRole): RedirectResponse
    {
        $deleteRole->handle($this->actor($request), $role);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':role deleted.', ['role' => $role->label])]);

        return back();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
