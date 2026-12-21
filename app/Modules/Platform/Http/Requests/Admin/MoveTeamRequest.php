<?php

namespace App\Modules\Platform\Http\Requests\Admin;

use App\Modules\Platform\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the new parent of a team; null moves it to the top level. The
 * route authorises `platform.team.update`; `MoveTeam` checks the tree rules
 * on fresh data.
 */
class MoveTeamRequest extends FormRequest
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
            'parent_id' => ['present', 'nullable', 'integer', Rule::exists('teams', 'id')],
        ];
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
