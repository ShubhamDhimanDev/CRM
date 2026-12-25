<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Models\AssignmentRule;
use Illuminate\Support\Facades\DB;

/**
 * Switches an assignment rule on or off (DES-0007 "Assignment"). Audited
 * through `RecordsAudit`. The caller authorises
 * `leads.assignment_rule.update`.
 */
class SetAssignmentRuleActive
{
    public function handle(?User $actor, AssignmentRule $rule, bool $isActive): AssignmentRule
    {
        return DB::transaction(function () use ($rule, $isActive): AssignmentRule {
            $rule = AssignmentRule::query()->lockForUpdate()->findOrFail($rule->id);
            $rule->is_active = $isActive;
            $rule->save();

            return $rule;
        });
    }
}
