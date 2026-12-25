<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Models\AssignmentRule;
use Illuminate\Support\Facades\DB;

/**
 * Archives an assignment rule or brings it back (K13: never deleted). It
 * comes back last and switched off, so that it gives nobody leads until
 * somebody has looked at it. Audited through `RecordsAudit`. The caller
 * authorises `leads.assignment_rule.update`.
 */
class SetAssignmentRuleArchived
{
    public function handle(?User $actor, AssignmentRule $rule, bool $isArchived): AssignmentRule
    {
        return DB::transaction(function () use ($rule, $isArchived): AssignmentRule {
            AssignmentRule::query()->lockForUpdate()->get(['id']);
            $rule = AssignmentRule::query()->findOrFail($rule->id);

            if (($rule->archived_at !== null) !== $isArchived) {
                $rule->fill($isArchived
                    ? ['archived_at' => now()]
                    : ['archived_at' => null, 'is_active' => false, 'position' => (int) AssignmentRule::query()->max('position') + 1]);
                $rule->save();
            }

            return $rule;
        });
    }
}
