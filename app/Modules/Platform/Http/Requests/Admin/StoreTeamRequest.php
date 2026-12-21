<?php

namespace App\Modules\Platform\Http\Requests\Admin;

use App\Modules\Platform\Data\TeamData;
use App\Modules\Platform\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a new team. The route authorises `platform.team.update`;
 * `CreateTeam` checks the name among its siblings and the tree rules on
 * fresh data.
 */
class StoreTeamRequest extends FormRequest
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
            'parent_id' => ['present', 'nullable', 'integer', Rule::exists('teams', 'id')],
        ];
    }

    public function toData(): TeamData
    {
        return new TeamData(
            name: $this->string('name')->toString(),
            type: $this->string('type')->toString(),
        );
    }

    /**
     * The chosen parent; null for a top-level team.
     */
    public function parentTeam(): ?Team
    {
        $parentId = $this->validated('parent_id');

        return is_numeric($parentId) ? Team::query()->findOrFail((int) $parentId) : null;
    }
}
