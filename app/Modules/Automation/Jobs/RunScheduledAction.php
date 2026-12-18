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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Runs one scheduled rule step (DES-0008 "Running a step"), on the
 * `automation` queue.
 *
 * Claims the step (`queued` -> `running`), so a doubled dispatch runs it
 * once. Then, in order: skipped when the rule is switched off or archived
 * (`skipped_rule_inactive`); when the rule's, trigger's, a condition's or
 * the action's module is disabled or not registered
 * (`skipped_module_disabled`, ADR-0009 section 5); when the subject is gone
 * or of a type the action does not take, or the action's guard refuses
 * (`skipped_guard`); when a condition fails (`skipped_condition`).
 * Otherwise the action's `handle()` runs inside a transaction together with
 * the run log row (`succeeded`).
 *
 * Every attempt writes one `automation_runs` row. An exception from a
 * condition, the guard or the action is caught: the action's writes roll
 * back, the attempt is logged as `failed` and reported, and the step is
 * released for a retry after 1, then 5 minutes. After the third failed
 * attempt the step is `failed` and `AutomationRuleFailed` is dispatched.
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

    public function __construct(public int $scheduledActionId)
    {
        $this->onQueue(QueueName::Automation->value);
        $this->afterCommit();
    }

    public function handle(AutomationRegistry $registry): void
    {
        $now = CarbonImmutable::now('UTC');

        $claimed = ScheduledAction::query()
            ->whereKey($this->scheduledActionId)
            ->where('status', ScheduledActionStatus::Queued)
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

                $this->finish($scheduledAction, RunOutcome::Succeeded, null, $startedAt);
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
     * Logs a failed attempt and releases the step for a retry, or marks it
     * failed after the last attempt.
     */
    private function recordFailure(ScheduledAction $scheduledAction, Throwable $exception, int|float $startedAt): void
    {
        $message = class_basename($exception).': '.Str::squish($exception->getMessage());
        $run = $this->finish($scheduledAction, RunOutcome::Failed, $message, $startedAt);

        if ($scheduledAction->attempts < self::MAX_ATTEMPTS) {
            $this->release(self::RETRY_DELAYS[min($scheduledAction->attempts, count(self::RETRY_DELAYS)) - 1]);

            return;
        }

        AutomationRuleFailed::dispatch($scheduledAction->rule_id, $scheduledAction->id, $run->id);
    }

    /**
     * Writes the run log row and moves the step to the status of the outcome.
     */
    private function finish(ScheduledAction $scheduledAction, RunOutcome $outcome, ?string $message, int|float $startedAt): AutomationRun
    {
        $now = CarbonImmutable::now('UTC');

        $run = AutomationRun::query()->create([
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

        $retry = $outcome === RunOutcome::Failed && $scheduledAction->attempts < self::MAX_ATTEMPTS;

        $scheduledAction->forceFill([
            'status' => match (true) {
                $outcome === RunOutcome::Succeeded => ScheduledActionStatus::Done,
                $outcome === RunOutcome::Failed => $retry ? ScheduledActionStatus::Queued : ScheduledActionStatus::Failed,
                default => ScheduledActionStatus::Skipped,
            },
            'finished_at' => $retry ? null : $now,
        ])->save();

        return $run;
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
