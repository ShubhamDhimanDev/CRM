<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Every team for the users and teams admin pages (TASK-0024), archived
 * teams included, by name. The page builds the tree from `parentId`.
 */
class TeamList
{
    /**
     * @return list<array{id: int, name: string, type: string, parentId: int|null, isArchived: bool, memberCount: int}>
     */
    public function all(): array
    {
        return array_values(Team::query()
            ->select(['id', 'name', 'type', 'parent_id', 'archived_at'])
            ->withCount(['members' => fn (Builder $members) => $members->whereNull('deactivated_at')])
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (Team $team): array => [
                'id' => $team->id,
                'name' => $team->name,
                'type' => $team->type,
                'parentId' => $team->parent_id,
                'isArchived' => $team->isArchived(),
                'memberCount' => (int) $team->getAttribute('members_count'),
            ])
            ->all());
    }

    /**
     * The same teams with their active members, for the teams page.
     *
     * @return list<array{id: int, name: string, type: string, parentId: int|null, isArchived: bool, memberCount: int, members: list<array{id: int, name: string, isManager: bool}>}>
     */
    public function withMembers(): array
    {
        $members = [];

        $rows = DB::table('team_user')
            ->join('users', 'users.id', '=', 'team_user.user_id')
            ->whereNull('users.deactivated_at')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->get(['team_user.team_id', 'team_user.is_manager', 'users.id', 'users.name']);

        foreach ($rows as $row) {
            $members[(int) $row->team_id][] = [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'isManager' => (bool) $row->is_manager,
            ];
        }

        return array_map(fn (array $team): array => [...$team, 'members' => $members[$team['id']] ?? []], $this->all());
    }
}
