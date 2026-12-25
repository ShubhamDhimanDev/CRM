<?php

namespace App\Modules\Automation\Jobs;

use App\Modules\Automation\Contracts\Action;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Data\ActionContext;
use App\Modules\Automation\Enums\RunOutcome;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Events\AutomationRuleFailed;
use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Platform\Enums\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Runs one scheduled rule step (DES-0008 "Running a step"), on the
 * `automation` queue.
 *
 * Claims the step (`queued` -> `running`) with the token its dispatch gave
 * it (`claimAndDispatch()`), so a doubled dispatch runs it once and the job
 * of an earlier claim does nothing. Then, in order: skipped when the rule
 * is switched off or archived (`skipped_rule_inactive`); when the rule's, trigger's, a condition's or
 * the action's module is disabled or not registered
 * (`skipped_module_disabled`, ADR-0009 section 5); when the subject is gone
 * or of a type the action does not take, when it is a step before an anchor
 * that has passed meanwhile, when a later step replaces it (`latest_only`),
 * or when the action's guard refuses
 * (`skipped_guard`); when a condition fails (`skipped_condition`).
 * Otherwise the action's `handle()` runs inside a transaction together with
 * the run log row (`succeeded`).
 *
 * Every attempt writes one `automation_runs` row. An exception from a
 * condition, the guard or the action is caught: the action's writes roll
 * back, the attempt is logged as `failed` and reported, and the step is
 * released for a retry after 1, then 5 minutes. After the third failed
 * attempt the step is `failed` and `AutomationRuleFailed` is dispatched; if
 * the queue refuses the alert, the sweep dispatches it later. A step
 * cancelled while it was running is not retried.
 *
 * Only a step still `running` under this job's token is finished: when the
 * sweep has given the step to another job because this run took too long,
 * the late run's writes roll back and the step is left alone.
 *
 * Catching the exception keeps one failing step from breaking anything
 * else, even on the `sync` queue.
 */
class RunScheduledAction implements ShouldQueue
{
    use Queueable;

    /**
     * Attempts before a step is marked failed.
     */
    public const int MAX_ATTEMPTS = 3;

    /**
     * Seconds to wait before the second and the third attempt.
     *
     * @var list<int>
     */
    public const array RETRY_DELAYS = [60, 300];

    /**
     * The width of `automation_runs.message`.
     */
    private const int MAX_MESSAGE_LENGTH = 1000;

    /**
     * Matches the step attempts; releases for a retry count as attempts.
     */
    public int $tries = self::MAX_ATTEMPTS;

    /**
     * Seconds a run may take: below the queue's `retry_after` (90), so a job
     * never runs twice at once, and far below the sweep's 15 minutes.
     */
    public int $timeout = 60;

    /**
     * @param  string|null  $claimToken  The `claim_token` of the claim this job was dispatched for
     */
    public function __construct(public int $scheduledActionId, public ?string $claimToken = null)
    {
        $this->onQueue(QueueName::Automation->value);
        $this->afterCommit();
    }

    /**
     * Claims the step for a new job (-> `queued`, with a fresh token) and
     * pushes that job, unless the step no longer matches the query. When the
     * queue refuses the job, the step goes back to `pending` for the next sweep.
     *
     * @param  Builder<ScheduledAction>  $claimable  The state the step must still be in
     * @return bool Whether the step was claimed
     *
     * @throws Throwable when the queue refuses the job
     */
    public static function claimAndDispatch(int $scheduledActionId, Builder $claimable): bool
    {
        $token = Str::random(32);

        $claimed = $claimable->whereKey($scheduledActionId)->update([
            'status' => ScheduledActionStatus::Queued,
            'claimed_at' => CarbonImmutable::now('UTC'),
            'claim_token' => $token,
        ]);

        if ($claimed !== 1) {
            return false;
        }

        try {
            self::dispatch($scheduledActionId, $token);
        } catch (Throwable $exception) {
            ScheduledAction::query()
                ->whereKey($scheduledActionId)
                ->where('status', ScheduledActionStatus::Queued)
                ->where('claim_token', $token)
                ->update(['status' => ScheduledActionStatus::Pending, 'claimed_at' => null, 'claim_token' => null]);

            throw $exception;
        }

        return true;
    }

    /**
     * Announces a step that failed for good and records that it did, so the
     * sweep announces only the steps whose announcement did not get through.
     *
     * @throws Throwable when the queue refuses the alert
     */
    public static function announceFailure(ScheduledAction $scheduledAction, int $runId): void
    {
        AutomationRuleFailed::dispatch($scheduledAction->rule_id, $scheduledAction->id, $runId);

        ScheduledAction::query()
            ->whereKey($scheduledAction->id)
            ->update(['failure_announced_at' => CarbonImmutable::now('UTC')]);
    }

    public function handle(AutomationRegistry $registry): void
    {
        $now = CarbonImmutable::now('UTC');

        $claimed = ScheduledAction::query()
            ->whereKey($this->scheduledActionId)
            ->where('status', ScheduledActionStatus::Queued)
            ->where('claim_token', $this->claimToken)
            ->update([
                'status' => ScheduledActionStatus::Running,
                'claimed_at' => $now,
                'attempts' => DB::raw('attempts + 1'),
            ]);

        if ($claimed !== 1) {
            return;
        }

        $scheduledAction = ScheduledAction::query()->with('rule')->findOrFail($this->scheduledActionId);
        $action = $registry->action($scheduledAction->action);
        $subject = $this->subjectOf($scheduledAction);
        $startedAt = hrtime(true);

        try {
            $skip = $this->skipReason($scheduledAction, $registry, $action, $subject);

            if ($skip !== null || $action === null || $subject === null) {
                $this->finish($scheduledAction, $skip[0] ?? RunOutcome::SkippedGuard, $skip[1] ?? null, $startedAt);

                return;
            }

            DB::transaction(function () use ($scheduledAction, $action, $subject, $startedAt): void {
                $action->handle($subject, $this->params($scheduledAction), $this->actionContext($scheduledAction));

                if ($this->finish($scheduledAction, RunOutcome::Succeeded, null, $startedAt) === null) {
                    throw new RuntimeException("Scheduled action [{$scheduledAction->id}] took too long and was given to another job; this run was rolled back.");
                }
            });
        } catch (Throwable $exception) {
            report($exception);

            $this->recordFailure($scheduledAction, $exception, $startedAt);
        }
    }

    /**
     * The outcome and message of a step that must not run, or null.
     *
     * @return array{RunOutcome, string}|null
     */
    private function skipReason(ScheduledAction $scheduledAction, AutomationRegistry $registry, ?Action $action, ?Model $subject): ?array
    {
        $rule = $scheduledAction->rule;

        if (! $rule->isRunnable()) {
            return [RunOutcome::SkippedRuleInactive, 'The rule is switched off or archived.'];
        }

        $conditions = $scheduledAction->context['conditions'] ?? $rule->conditions ?? [];
        $moduleReason = $registry->unavailableModuleReason($rule, $scheduledAction->action, $conditions);

        if ($moduleReason !== null) {
            return [RunOutcome::SkippedModuleDisabled, $moduleReason];
        }

        if ($action === null || $subject === null) {
            return [RunOutcome::SkippedGuard, "The subject [{$scheduledAction->subject_type}:{$scheduledAction->subject_id}] no longer exists."];
        }

        if (! in_array($scheduledAction->subject_type, $action->subjectTypes(), true)) {
            return [RunOutcome::SkippedGuard, "Action [{$action->key()}] does not take a [{$scheduledAction->subject_type}] subject."];
        }

        $passedAnchor = $this->passedAnchor($scheduledAction);

        if ($passedAnchor !== null) {
            return [RunOutcome::SkippedGuard, $passedAnchor];
        }

        $laterStep = $this->laterDueStep($scheduledAction);

        if ($laterStep !== null) {
            return [RunOutcome::SkippedGuard, "The later step [{$laterStep->step}] was due as well, and only the latest one runs."];
        }

        $context = $this->triggerContext($scheduledAction);

        foreach ($conditions as $stored) {
            $condition = $registry->condition($stored['condition']);

            if ($condition !== null && ! $condition->passes($subject, $stored['params'], $context)) {
                return [RunOutcome::SkippedCondition, "Condition [{$stored['condition']}] did not pass."];
            }
        }

        if (! $action->guard($subject, $this->params($scheduledAction), $context)) {
            return [RunOutcome::SkippedGuard, "The guard of action [{$action->key()}] refused."];
        }

        return null;
    }

    /**
     * Why a step planned before its anchor must no longer run: the anchor has
     * passed, because the sweep, the worker or a retry was late. Null for
     * every other step.
     */
    private function passedAnchor(ScheduledAction $scheduledAction): ?string
    {
        $anchorAt = $scheduledAction->context['anchor_at'] ?? null;

        if ($anchorAt === null) {
            return null;
        }

        $anchorAt = CarbonImmutable::parse($anchorAt)->utc();

        if (! $scheduledAction->due_at->lessThan($anchorAt) || $anchorAt->isFuture()) {
            return null;
        }

        $anchor = $scheduledAction->context['anchor'] ?? '';

        return "The anchor [{$anchor}] at {$anchorAt->toJSON()} had passed before the step could run.";
    }

    /**
     * The step that replaces a `latest_only` step after an outage: a later one
     * with the same action, for the same firing or anchor time of the rule,
     * that is due by now too. Null for every other step.
     */
    private function laterDueStep(ScheduledAction $scheduledAction): ?ScheduledAction
    {
        if (($scheduledAction->context['latest_only'] ?? false) !== true) {
            return null;
        }

        return ScheduledAction::query()
            ->where('rule_id', $scheduledAction->rule_id)
            ->where('subject_type', $scheduledAction->subject_type)
            ->where('subject_id', $scheduledAction->subject_id)
            ->where('action', $scheduledAction->action)
            ->where('due_at', '>', $scheduledAction->due_at)
            ->where('due_at', '<=', CarbonImmutable::now('UTC'))
            ->whereIn('status', [ScheduledActionStatus::Pending, ScheduledActionStatus::Queued, ScheduledActionStatus::Running, ScheduledActionStatus::Done])
            ->orderByDesc('due_at')
            ->get()
            ->first(fn (ScheduledAction $later): bool => $this->countsFrom($later) === $this->countsFrom($scheduledAction));
    }

    /**
     * What the time of a step counts from: its anchor time, or the firing of the trigger.
     *
     * @return array{string|null, string|null}
     */
    private function countsFrom(ScheduledAction $scheduledAction): array
    {
        $context = $scheduledAction->context ?? [];

        return isset($context['anchor'])
            ? [$context['anchor'], $context['anchor_at'] ?? null]
            : [null, $context['occurrence'] ?? null];
    }

    /**
     * Logs a failed attempt and releases the step for a retry, or marks it
     * failed after the last attempt. Does nothing when another job has the
     * step now.
     */
    private function recordFailure(ScheduledAction $scheduledAction, Throwable $exception, int|float $startedAt): void
    {
        $message = class_basename($exception).': '.Str::squish($exception->getMessage());
        $run = $this->finish($scheduledAction, RunOutcome::Failed, $message, $startedAt);

        if ($run === null) {
            return;
        }

        if ($scheduledAction->status === ScheduledActionStatus::Queued) {
            $this->release(self::RETRY_DELAYS[min($scheduledAction->attempts, count(self::RETRY_DELAYS)) - 1]);

            return;
        }

        if ($scheduledAction->status === ScheduledActionStatus::Failed) {
            rescue(fn () => self::announceFailure($scheduledAction, $run->id));
        }
    }

    /**
     * Moves the step to the status of the outcome and writes the run log row.
     *
     * @return AutomationRun|null Null, with nothing written, when another job has the step now
     */
    private function finish(ScheduledAction $scheduledAction, RunOutcome $outcome, ?string $message, int|float $startedAt): ?AutomationRun
    {
        $now = CarbonImmutable::now('UTC');

        return DB::transaction(function () use ($scheduledAction, $outcome, $message, $startedAt, $now): ?AutomationRun {
            $status = $this->leaveRunning(match (true) {
                $outcome === RunOutcome::Succeeded => ScheduledActionStatus::Done,
                $outcome !== RunOutcome::Failed => ScheduledActionStatus::Skipped,
                $scheduledAction->attempts < self::MAX_ATTEMPTS => ScheduledActionStatus::Queued,
                default => ScheduledActionStatus::Failed,
            }, $now);

            if ($status === null) {
                return null;
            }

            $scheduledAction->status = $status;

            return AutomationRun::query()->create([
                'rule_id' => $scheduledAction->rule_id,
                'scheduled_action_id' => $scheduledAction->id,
                'step' => $scheduledAction->step,
                'action' => $scheduledAction->action,
                'subject_type' => $scheduledAction->subject_type,
                'subject_id' => $scheduledAction->subject_id,
                'outcome' => $outcome,
                'message' => $message === null ? null : mb_substr($message, 0, self::MAX_MESSAGE_LENGTH),
                'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
                'ran_at' => $now,
            ]);
        });
    }

    /**
     * Moves the step out of `running` if this job still has it. A step that
     * would wait for a retry is cancelled instead when that was asked for
     * while it was running.
     *
     * @return ScheduledActionStatus|null The status the step got; null when another job has it now
     */
    private function leaveRunning(ScheduledActionStatus $status, CarbonImmutable $now): ?ScheduledActionStatus
    {
        $claimed = fn (): Builder => ScheduledAction::query()
            ->whereKey($this->scheduledActionId)
            ->where('status', ScheduledActionStatus::Running)
            ->where('claim_token', $this->claimToken);

        if ($status === ScheduledActionStatus::Queued) {
            if ($claimed()->whereNull('cancel_requested_at')->update(['status' => $status]) === 1) {
                return $status;
            }

            $status = ScheduledActionStatus::Cancelled;
        }

        return $claimed()->update(['status' => $status, 'finished_at' => $now]) === 1 ? $status : null;
    }

    private function subjectOf(ScheduledAction $scheduledAction): ?Model
    {
        $class = Relation::getMorphedModel($scheduledAction->subject_type);

        if ($class === null || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        return $class::query()->find($scheduledAction->subject_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function params(ScheduledAction $scheduledAction): array
    {
        return $scheduledAction->context['params'] ?? $scheduledAction->rule->step($scheduledAction->step)['params'] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    private function triggerContext(ScheduledAction $scheduledAction): array
    {
        $context = $scheduledAction->context ?? [];

        return [
            'trigger' => $context['trigger'] ?? $scheduledAction->rule->trigger,
            'occurrence' => $context['occurrence'] ?? null,
            'occurred_at' => $context['occurred_at'] ?? null,
            ...(isset($context['anchor']) ? ['anchor' => $context['anchor'], 'anchor_at' => $context['anchor_at'] ?? null] : []),
        ];
    }

    private function actionContext(ScheduledAction $scheduledAction): ActionContext
    {
        $occurredAt = $scheduledAction->context['occurred_at'] ?? null;

        return new ActionContext(
            idempotencyKey: $scheduledAction->idempotency_key,
            ruleKey: $scheduledAction->rule->key,
            stepKey: $scheduledAction->step,
            triggerKey: $scheduledAction->context['trigger'] ?? $scheduledAction->rule->trigger,
            occurredAt: $occurredAt === null ? $scheduledAction->due_at : CarbonImmutable::parse($occurredAt)->utc(),
            attempt: $scheduledAction->attempts,
        );
    }
}
