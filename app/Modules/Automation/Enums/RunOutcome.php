<?php

namespace App\Modules\Automation\Enums;

/**
 * The outcome of one attempt to run a rule step, stored in the run log (DES-0008 `automation_runs.outcome`).
 */
enum RunOutcome: string
{
    /**
     * The action ran.
     */
    case Succeeded = 'succeeded';

    /**
     * A rule condition no longer passed when the step was due.
     */
    case SkippedCondition = 'skipped_condition';

    /**
     * The action's run-time guard refused, or the subject is gone or of a type the action does not take.
     */
    case SkippedGuard = 'skipped_guard';

    /**
     * The rule's module, or the module of its trigger, a condition or the action, is disabled or not installed.
     */
    case SkippedModuleDisabled = 'skipped_module_disabled';

    /**
     * The rule was switched off or archived after the step was scheduled.
     */
    case SkippedRuleInactive = 'skipped_rule_inactive';

    /**
     * The action, a condition or the guard threw an exception.
     */
    case Failed = 'failed';
}
