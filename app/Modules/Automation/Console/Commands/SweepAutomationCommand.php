<?php

namespace App\Modules\Automation\Console\Commands;

use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Contracts\RecurringTrigger;
use App\Modules\Automation\Data\TriggerSubject;
use App\Modules\Automation\Enums\RunOutcome;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Jobs\EvaluateTrigger;
use App\Modules\Automation\Jobs\RunScheduledAction;
use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Automation\Models\AutomationSchedule;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Enums\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * The one timing mechanism of the install (DES-0008 N1, N8, "Sweep"):
 * scheduled every minute by the Automation provider, without overlapping
 * and on one server.
 *
 * 1. Recurring triggers: creates the missing `automation_schedules` rows,
 *    then fires each due row once. The row moves to its next occurrence in
 *    one conditional update (`WHERE next_run_at = <read value>`), so two
 *    sweeps never fire the same occurrence, and the occurrence id
 *    `schedule:<id>:<time>` makes its planning idempotent too. A missed
 *    occurrence (server down) fires once on the next sweep. Triggers of
 *    disabled modules move on without firing. An occurrence the queue
 *    refuses is put back for the next sweep.
 * 2. Stuck steps get a new job at once, with a new claim token that makes
 *    any earlier job of the step do nothing (`RunScheduledAction`):
 *    a step `running` for more than 15 minutes (its worker stopped), and a
 *    step `queued` for that long whose job is gone, which is certain only
 *    while the `automation` queue is empty. While the queue holds jobs the
 *    worker is just behind, so `queued` steps are left alone, except after
 *    6 hours. A `running` step that was cancelled meanwhile is `cancelled`,
 *    and one that already used all its attempts is `failed`, with a
 *    `failed` run row and `AutomationRuleFailed`.
 * 3. Failed steps whose `AutomationRuleFailed` did not get through to the
 *    queue are announced again.
 * 4. Due steps: up to 500 `pending` steps with `due_at <= now`, oldest
 *    first, are claimed (`pending` -> `queued`) one by one and dispatched
 *    only when the claim changed the row, so a doubled sweep dispatches
 *    each step once. The next sweep takes the rest. Stuck steps have a
 *    batch of their own and never take the place of due ones.
 *
 * A job the queue refuses is reported and its work left for the next sweep;
 * parts 2 to 4 stop at the first one.
 */
#[Signature('automation:sweep')]
#[Description('Fire due recurring triggers, recover stuck automation steps and dispatch due ones')]
class SweepAutomationCommand extends Command
{
    /**
     * The most due steps dispatched, and the most stuck steps recovered, per sweep.
     */
    public const int BATCH_SIZE = 500;

    /**
     * Minutes after which a crashed sweep's overlap lock expires. Short,
     * because two overlapping sweeps are harmless (every claim is
     * conditional) and Laravel's default of a day would stop all timed work.
     */
    public const int LOCK_MINUTES = 10;

    /**
     * Minutes after its claim a `running` step counts as stuck, and a
     * `queued` one while the `automation` queue is empty.
     */
    public const int STUCK_AFTER_MINUTES = 15;

    /**
     * Hours after its claim a `queued` step counts as stuck even though the
     * queue holds jobs, in case its own job is not among them.
     */
    public const int REQUEUE_AFTER_HOURS = 6;

    public function handle(AutomationRegistry $registry, ModuleRegistry $modules, Clock $clock): int
    {
        $queueIsEmpty = $this->queueIsEmpty();
        $fired = $this->fireRecurringTriggers($registry, $modules, $clock);
        $recovered = $this->recoverStuckSteps($queueIsEmpty);
        $this->announceFailures();
        $dispatched = $this->dispatchDueSteps();

        $this->components->info(sprintf(
            'Recurring triggers fired: %d. Stuck steps recovered: %d. Due steps dispatched: %d.',
            $fired,
            $recovered,
            $dispatched,
        ));

        return self::SUCCESS;
    }

    /**
     * Whether no job waits, is delayed or runs on the `automation` queue;
     * false when the queue cannot tell.
     */
    private function queueIsEmpty(): bool
    {
        return rescue(fn (): bool => Queue::connection()->size(QueueName::Automation->value) === 0, false);
    }

    private function fireRecurringTriggers(AutomationRegistry $registry, ModuleRegistry $modules, Clock $clock): int
    {
        $triggers = $registry->recurringTriggers();

        if ($triggers === []) {
            return 0;
        }

        $now = CarbonImmutable::now('UTC');
        $this->createMissingSchedules($triggers, $clock, $now);

        $due = AutomationSchedule::query()
            ->whereIn('trigger', array_keys($triggers))
            ->where('next_run_at', '<=', $now)
            ->orderBy('next_run_at')
            ->get();

        $fired = 0;

        foreach ($due as $schedule) {
            try {
                $fired += $this->fire($schedule, $triggers[$schedule->trigger], $modules, $clock, $now) ? 1 : 0;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $fired;
    }

    /**
     * @param  array<string, RecurringTrigger>  $triggers
     */
    private function createMissingSchedules(array $triggers, Clock $clock, CarbonImmutable $now): void
    {
        $existing = AutomationSchedule::query()->whereIn('trigger', array_keys($triggers))->pluck('trigger')->all();

        foreach (array_diff_key($triggers, array_flip($existing)) as $key => $trigger) {
            try {
                AutomationSchedule::query()->insertOrIgnore([
                    'trigger' => $key,
                    'next_run_at' => $trigger->nextOccurrence($now, $clock)->utc(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /**
     * Moves the schedule to its next occurrence and fires the occurrence it
     * held, unless another sweep moved it first or its module is disabled.
     */
    private function fire(AutomationSchedule $schedule, RecurringTrigger $trigger, ModuleRegistry $modules, Clock $clock, CarbonImmutable $now): bool
    {
        $occurrence = $schedule->next_run_at->utc();
        $next = $trigger->nextOccurrence($now, $clock)->utc();

        if (! $next->greaterThan($now)) {
            Log::warning('A recurring trigger returned a next occurrence that is not in the future; it was not fired.', [
                'trigger' => $trigger->key(),
                'next_occurrence' => $next->toJSON(),
            ]);

            return false;
        }

        $moved = AutomationSchedule::query()
            ->whereKey($schedule->id)
            ->where('next_run_at', $occurrence)
            ->update(['last_run_at' => $occurrence, 'next_run_at' => $next, 'updated_at' => $now]);

        if ($moved !== 1 || ! $modules->isEnabled($trigger->module())) {
            return false;
        }

        try {
            EvaluateTrigger::dispatch(
                $trigger->key(),
                new TriggerSubject($schedule->getMorphClass(), $schedule->id),
                "schedule:{$schedule->id}:{$occurrence->getTimestamp()}",
                $occurrence,
            );
        } catch (Throwable $exception) {
            AutomationSchedule::query()
                ->whereKey($schedule->id)
                ->where('next_run_at', $next)
                ->update(['last_run_at' => $schedule->last_run_at, 'next_run_at' => $occurrence]);

            throw $exception;
        }

        return true;
    }

    private function recoverStuckSteps(bool $queueIsEmpty): int
    {
        $now = CarbonImmutable::now('UTC');
        $stuckBefore = $now->subMinutes(self::STUCK_AFTER_MINUTES);
        $lostBefore = $queueIsEmpty ? $stuckBefore : $now->subHours(self::REQUEUE_AFTER_HOURS);

        $stuck = ScheduledAction::query()
            ->where(fn (Builder $query): Builder => $query
                ->where(fn (Builder $running): Builder => $running->where('status', ScheduledActionStatus::Running)->where('claimed_at', '<', $stuckBefore))
                ->orWhere(fn (Builder $queued): Builder => $queued->where('status', ScheduledActionStatus::Queued)->where('claimed_at', '<', $lostBefore)))
            ->orderBy('id')
            ->limit(self::BATCH_SIZE)
            ->get();

        $recovered = 0;

        foreach ($stuck as $step) {
            try {
                $recovered += $this->recover($step, $now) ? 1 : 0;
            } catch (Throwable $exception) {
                report($exception);

                break;
            }
        }

        return $recovered;
    }

    /**
     * Fails, cancels or dispatches again one stuck step, unless it changed
     * since it was read.
     *
     * @throws Throwable when the queue refuses a job
     */
    private function recover(ScheduledAction $step, CarbonImmutable $now): bool
    {
        $unchanged = ScheduledAction::query()
            ->whereKey($step->id)
            ->where('status', $step->status)
            ->where('claimed_at', $step->claimed_at)
            ->where('claim_token', $step->claim_token);

        if ($step->attempts >= RunScheduledAction::MAX_ATTEMPTS) {
            $run = DB::transaction(fn (): ?AutomationRun => $unchanged->update(['status' => ScheduledActionStatus::Failed, 'finished_at' => $now]) === 1
                ? $this->logStuckFailure($step, $now)
                : null);

            if ($run !== null) {
                RunScheduledAction::announceFailure($step, $run->id);
            }

            return $run !== null;
        }

        if ($step->cancel_requested_at !== null) {
            return $unchanged->update(['status' => ScheduledActionStatus::Cancelled, 'finished_at' => $now]) === 1;
        }

        return RunScheduledAction::claimAndDispatch($step->id, $unchanged->whereNull('cancel_requested_at'));
    }

    /**
     * Logs a step that stopped on its last attempt.
     */
    private function logStuckFailure(ScheduledAction $step, CarbonImmutable $now): AutomationRun
    {
        return AutomationRun::query()->create([
            'rule_id' => $step->rule_id,
            'scheduled_action_id' => $step->id,
            'step' => $step->step,
            'action' => $step->action,
            'subject_type' => $step->subject_type,
            'subject_id' => $step->subject_id,
            'outcome' => RunOutcome::Failed,
            'message' => "The step stopped without finishing on attempt {$step->attempts} of ".RunScheduledAction::MAX_ATTEMPTS.'.',
            'duration_ms' => null,
            'ran_at' => $now,
        ]);
    }

    /**
     * Announces the failed steps whose announcement was never recorded. One
     * that is announced twice still alerts once (`NotifyRuleFailed`).
     */
    private function announceFailures(): void
    {
        $unannounced = ScheduledAction::query()
            ->where('status', ScheduledActionStatus::Failed)
            ->whereNull('failure_announced_at')
            ->withMax('runs as last_run_id', 'id')
            ->orderBy('id')
            ->limit(self::BATCH_SIZE)
            ->get();

        foreach ($unannounced as $step) {
            try {
                RunScheduledAction::announceFailure($step, (int) $step->getAttribute('last_run_id'));
            } catch (Throwable $exception) {
                report($exception);

                return;
            }
        }
    }

    private function dispatchDueSteps(): int
    {
        $ids = ScheduledAction::query()
            ->where('status', ScheduledActionStatus::Pending)
            ->where('due_at', '<=', CarbonImmutable::now('UTC'))
            ->orderBy('due_at')
            ->orderBy('id')
            ->limit(self::BATCH_SIZE)
            ->pluck('id');

        $dispatched = 0;

        foreach ($ids as $id) {
            try {
                $dispatched += RunScheduledAction::claimAndDispatch($id, ScheduledAction::query()->where('status', ScheduledActionStatus::Pending)) ? 1 : 0;
            } catch (Throwable $exception) {
                report($exception);

                break;
            }
        }

        return $dispatched;
    }
}
