<?php

namespace App\Modules\Automation\Actions;

use App\Models\User;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\ScheduledAction;
use Illuminate\Support\Facades\DB;

/**
 * Switches a rule on or off (DES-0008 N3). Switching it off cancels its
 * unfinished steps for good; switching it on counts from then on. It works
 * also for a rule whose module is gone. The caller authorises
 * `automation.rule.update`.
 */
class SetAutomationRuleActive
{
    public function handle(User $actor, AutomationRule $rule, bool $isActive): AutomationRule
    {
        return DB::transaction(function () use ($actor, $rule, $isActive): AutomationRule {
            $rule = AutomationRule::query()->whereNull('archived_at')->lockForUpdate()->findOrFail($rule->id);

            if ($rule->is_active !== $isActive) {
                $rule->update(['is_active' => $isActive, 'updated_by' => $actor->id]);
            }

            if (! $isActive) {
                ScheduledAction::cancel(ScheduledAction::query()->where('rule_id', $rule->id));
            }

            return $rule;
        });
    }
}
