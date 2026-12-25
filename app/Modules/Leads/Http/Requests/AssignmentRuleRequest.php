<?php

namespace App\Modules\Leads\Http\Requests;

use App\Modules\Leads\Actions\AssignmentRuleRules;
use App\Modules\Leads\Data\AssignmentConditions;
use App\Modules\Leads\Data\AssignmentRuleData;
use App\Modules\Leads\Enums\AssignmentStrategy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The assignment rule form. `AssignmentRuleRules` checks what is chosen; the
 * route authorises `leads.assignment_rule.update`.
 */
class AssignmentRuleRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:'.AssignmentRuleRules::NAME_MAX],
            'strategy' => ['required', Rule::enum(AssignmentStrategy::class)],
            'users' => ['present', 'array', 'list'],
            'users.*' => ['integer'],
            'team_id' => ['nullable', 'integer'],
            'is_active' => ['required', 'boolean'],
            'conditions' => ['present', 'array:pipelines,sources,service_areas,channels'],
            'conditions.pipelines' => ['sometimes', 'array', 'list'],
            'conditions.pipelines.*' => ['integer'],
            'conditions.sources' => ['sometimes', 'array', 'list'],
            'conditions.sources.*' => ['integer'],
            'conditions.service_areas' => ['sometimes', 'array', 'list'],
            'conditions.service_areas.*' => ['integer'],
            'conditions.channels' => ['sometimes', 'array', 'list'],
            'conditions.channels.*' => ['string'],
        ];
    }

    public function ruleData(): AssignmentRuleData
    {
        $userIds = [];

        foreach ((array) $this->validated('users') as $userId) {
            if (is_numeric($userId)) {
                $userIds[] = (int) $userId;
            }
        }

        return new AssignmentRuleData(
            name: $this->string('name')->toString(),
            strategy: $this->enum('strategy', AssignmentStrategy::class) ?? AssignmentStrategy::RoundRobin,
            userIds: $userIds,
            conditions: AssignmentConditions::fromArray((array) $this->validated('conditions')),
            teamId: $this->filled('team_id') ? $this->integer('team_id') : null,
            isActive: $this->boolean('is_active'),
        );
    }
}
