<?php

namespace App\Modules\Platform\Queries;

use App\Models\User;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The active users who have one of the default roles, for alerts a design
 * addresses to a role, for example `accounts`. For who may do something use
 * `PermissionHolders`. Read fresh from the database, so a change made a
 * moment ago counts. Spatie stays inside Platform.
 */
class RoleHolders
{
    /**
     * @return Collection<int, User> Ordered by id
     */
    public function activeUsersWith(DefaultRole $role): Collection
    {
        return User::query()
            ->whereNull('deactivated_at')
            ->whereHas('roles', fn (Builder $roles): Builder => $roles->where('name', $role->value))
            ->orderBy('id')
            ->get();
    }
}
