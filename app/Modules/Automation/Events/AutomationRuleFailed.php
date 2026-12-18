<?php

namespace App\Modules\Automation\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A rule step failed on its last try (DES-0008 "Running a step"). Carries ids only.
 */
final readonly class AutomationRuleFailed
{
    use Dispatchable;

    /**
     * @param  int  $ruleId  The failed rule
     * @param  int  $scheduledActionId  The step that failed
     * @param  int  $runId  The run log row of the last try
     */
    public function __construct(
        public int $ruleId,
        public int $scheduledActionId,
        public int $runId,
    ) {}
}
