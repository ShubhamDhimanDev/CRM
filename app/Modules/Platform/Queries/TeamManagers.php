<?php

namespace App\Modules\Platform\Queries;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The active users marked as manager of a team or of a team above it, for
 * team alerts and escalation (DES-0008 "Staff notifications"). Read fresh
 * from the database, so a change made a moment ago counts.
 */
class TeamManagers
{
    /**
     * @return Collection<int, User> Ordered by id; empty without a team
     */
    public function of(?int $teamId): Collection
    {
        $parents = TeamTree::freshParents();
        $teamIds = [];

        while ($teamId !== null && ! in_array($teamId, $teamIds, true)) {
            $teamIds[] = $teamId;
            $teamId = $parents[$teamId] ?? null;
        }

        return User::query()
            ->whereNull('deactivated_at')
            ->whereIn('id', DB::table('team_user')->select('user_id')->whereIn('team_id', $teamIds)->where('is_manager', true))
            ->orderBy('id')
            ->get();
    }
}
