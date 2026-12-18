<?php

namespace App\Modules\Platform\Data;

/**
 * The teams a user belongs to, for `Actions\UpdateUserTeams` (DES-0003
 * "Teams and users"). A user with teams has exactly one primary team, one
 * of their teams (A5); a user without teams has none.
 */
final readonly class UserTeamsData
{
    /**
     * @param  list<int>  $teamIds  Every team the user belongs to afterwards
     * @param  int|null  $primaryTeamId  One of `$teamIds`; null only when `$teamIds` is empty
     * @param  list<int>  $managedTeamIds  The teams of `$teamIds` the user manages (escalation and team alerts)
     */
    public function __construct(
        public array $teamIds,
        public ?int $primaryTeamId = null,
        public array $managedTeamIds = [],
    ) {}

    /**
     * The values as validated.
     *
     * @return array{teams: list<int>, primary_team_id: int|null, managed_teams: list<int>}
     */
    public function toArray(): array
    {
        return [
            'teams' => $this->teamIds,
            'primary_team_id' => $this->primaryTeamId,
            'managed_teams' => $this->managedTeamIds,
        ];
    }
}
