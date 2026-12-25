<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Data\AssignmentConditions;
use App\Modules\Leads\Data\AssignmentRuleData;
use App\Modules\Leads\Models\AssignmentRule;
use App\Modules\Pipelines\Actions\PipelineKeys;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds an assignment rule after the others, or changes one (DES-0007
 * "Assignment"); deals keep the owner they have. The rule is audited through
 * `RecordsAudit` and its users as `leads.assignment_rule.users_changed`. The
 * caller authorises `leads.assignment_rule.update`.
 */
class SaveAssignmentRule
{
    public function __construct(
        private readonly PipelineKeys $keys,
        private readonly AssignmentRuleRules $rules,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  AssignmentRule|null  $rule  Null adds one
     *
     * @throws ValidationException keyed `name`, `conditions.<key>`, `users` or `team_id`
     */
    public function handle(?User $actor, ?AssignmentRule $rule, AssignmentRuleData $data): AssignmentRule
    {
        return DB::transaction(function () use ($actor, $rule, $data): AssignmentRule {
            $name = $this->rules->name($data->name);

            // All rules are locked, so that two new ones get different places.
            AssignmentRule::query()->lockForUpdate()->get(['id']);

            $rule = $rule === null
                ? new AssignmentRule([
                    'key' => $this->keys->keyFor(null, $name, fn (string $candidate): bool => AssignmentRule::query()->where('key', $candidate)->exists(), 'rule'),
                    'position' => (int) AssignmentRule::query()->max('position') + 1,
                    'conditions' => [],
                ])
                : AssignmentRule::query()->findOrFail($rule->id);

            $before = $this->users($rule);
            $userIds = $this->rules->users($data->strategy, $data->userIds, array_keys($before));

            $rule->fill([
                'name' => $name,
                'conditions' => $this->rules->conditions($data->conditions, AssignmentConditions::fromArray($rule->conditions))->toArray(),
                'strategy' => $data->strategy,
                'team_id' => $this->rules->teamId($data->teamId, $rule->team_id),
                'is_active' => $data->isActive,
            ])->save();

            if (array_keys($before) !== $userIds) {
                $places = [];

                foreach ($userIds as $position => $userId) {
                    $places[$userId] = ['position' => $position];
                }

                $rule->users()->sync($places);
                $rule->unsetRelation('users');

                $this->recordAudit->handle(new AuditEntry(
                    event: AssignmentRule::ALIAS.'.users_changed',
                    subject: $rule,
                    before: ['users' => array_values($before)],
                    after: ['users' => array_values($this->users($rule))],
                    actorId: $actor?->id,
                ));
            }

            return $rule;
        });
    }

    /**
     * The rule's users in rotation order: their names for the audit log, by
     * id.
     *
     * @return array<int, string>
     */
    private function users(AssignmentRule $rule): array
    {
        $users = [];

        if ($rule->exists) {
            foreach ($rule->users()->get() as $user) {
                $users[$user->id] = "{$user->name} (#{$user->id})";
            }
        }

        return $users;
    }
}
