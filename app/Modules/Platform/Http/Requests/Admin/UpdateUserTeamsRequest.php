<?php

namespace App\Modules\Platform\Http\Requests\Admin;

use App\Modules\Platform\Data\UserTeamsData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a user's teams, managed teams and primary team. The route
 * authorises `platform.user.update`; `UpdateUserTeams` checks the teams, the
 * primary and managed teams and the delegation limits on fresh data.
 */
class UpdateUserTeamsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'teams' => ['present', 'list'],
            'teams.*' => ['required', 'integer', 'distinct'],
            'managed_teams' => ['present', 'list'],
            'managed_teams.*' => ['required', 'integer', 'distinct'],
            'primary_team_id' => ['nullable', 'integer', 'required_with:teams.0'],
        ];
    }

    /**
     * The validated input as the Action's data.
     */
    public function toData(): UserTeamsData
    {
        /** @var list<int|string> $teams */
        $teams = $this->validated('teams');
        /** @var list<int|string> $managedTeams */
        $managedTeams = $this->validated('managed_teams');
        $primaryTeamId = $this->validated('primary_team_id');

        return new UserTeamsData(
            teamIds: array_map(intval(...), $teams),
            primaryTeamId: is_numeric($primaryTeamId) ? (int) $primaryTeamId : null,
            managedTeamIds: array_map(intval(...), $managedTeams),
        );
    }
}
