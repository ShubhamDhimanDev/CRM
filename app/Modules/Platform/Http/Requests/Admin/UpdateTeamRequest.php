<?php

namespace App\Modules\Platform\Http\Requests\Admin;

use App\Modules\Platform\Data\TeamData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a team's name and type. The route authorises
 * `platform.team.update`; `UpdateTeam` checks the name among its siblings
 * on fresh data.
 */
class UpdateTeamRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', 'max:50'],
        ];
    }

    public function toData(): TeamData
    {
        return new TeamData(
            name: $this->string('name')->toString(),
            type: $this->string('type')->toString(),
        );
    }
}
