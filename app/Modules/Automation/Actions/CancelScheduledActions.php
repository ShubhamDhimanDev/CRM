<?php

namespace App\Modules\Automation\Actions;

use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\ScheduledAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Cancels the steps still waiting to run for a subject (DES-0008
 * "Cancelling and re-planning", N5): for example Quotes on `DealWon`,
 * Scheduling on `BookingCancelled`, Billing on `InvoicePaid`. The owning
 * module calls it from its own listener, inside its transaction if it has
 * one.
 *
 * Steps that are `pending` or `queued` (pushed to the queue or waiting for
 * a retry) become `cancelled`; a queued job then finds nothing to claim.
 * A step that is already running finishes that attempt, where the action's
 * own run-time guard is what stops a wrong effect (N5), but it is never
 * retried or recovered afterwards.
 */
class CancelScheduledActions
{
    /**
     * @param  Model  $subject  The record the steps are about
     * @param  string|null  $ruleKey  Only the steps of this rule; null for every rule
     * @return int The number of steps cancelled, running ones included
     */
    public function handle(Model $subject, ?string $ruleKey = null): int
    {
        return ScheduledAction::cancel(ScheduledAction::query()
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->when($ruleKey !== null, fn (Builder $query): Builder => $query->whereIn(
                'rule_id',
                AutomationRule::query()->select('id')->where('key', $ruleKey),
            )));
    }
}
