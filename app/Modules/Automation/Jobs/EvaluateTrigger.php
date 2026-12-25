<?php

namespace App\Modules\Automation\Jobs;

use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Data\StepOffset;
use App\Modules\Automation\Data\TriggerSubject;
use App\Modules\Automation\Enums\OffsetDirection;
use App\Modules\Automation\Enums\RunOutcome;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Automation\Queries\ActiveRules;
use App\Modules\Automation\Queries\OffsetSettings;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Enums\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Plans the steps of every runnable rule of a trigger occurrence (DES-0008
 * "Rule evaluation", "Offsets, timezone and business days"), on the
 * `automation` queue.
 *
 * 1. Nothing happens while the trigger's module is disabled, or when the
 *    trigger is no longer registered or its subject is gone. The subject
 *    comes from the event through the trigger, or from a `TriggerSubject`
 *    (recurring triggers and re-planning).
 * 2. Each runnable rule of the trigger is checked against its conditions;
 *    a condition that cannot be checked now (its module is disabled or it
 *    throws) does not stop planning: the run-time check decides and logs.
 * 3. Each step becomes one `scheduled_actions` row, inserted with
 *    `insertOrIgnore` on its idempotency key, so a retried job plans
 *    nothing new (N4). Steps carry a snapshot of the rule's conditions and
 *    the step's parameters. A step without an offset is due now; a timed
 *    step is due at its offset from its anchor (`StepOffset`), stored in
 *    UTC. The key ends with the occurrence id for steps relative to the
 *    trigger, and with `<anchor>@<anchor time>` for steps relative to a
 *    declared anchor, so re-planning the same anchor time finds the same row.
 * 4. A step that cannot be planned is stored as `skipped` with one
 *    `skipped_guard` run row saying why: the subject has no time for its
 *    anchor, its offset setting has no whole-number value or one above the
 *    unit's limit, or it is a
 *    "before" step whose time had already passed when the trigger fired
 *    (for example a 24-hour reminder for a booking made 3 hours ahead) or
 *    whose anchor has passed by now (a late evaluation).
 * 5. Once every step of the rule is stored, the due ones (now or past) are
 *    claimed (`pending` -> `queued`) and dispatched as `RunScheduledAction`,
 *    each its own job; later steps wait for `automation:sweep`. A
 *    `latest_only` step needs the rows of the later steps to know whether it
 *    still runs.
 *
 * Re-planning (`$anchoredStepsOnly`, from `ReplanScheduledActions`) plans
 * only the steps relative to a declared anchor (DES-0010 amendment): a
 * pending step whose anchor time is unchanged is kept, one cancelled
 * earlier with the same anchor time is planned again, and the rule's other
 * unfinished steps relative to a declared anchor are cancelled: those of
 * the old anchor time, also when their step was renamed or removed since.
 *
 * A problem planning one rule does not stop the other rules. Once every
 * rule has been tried, the first such exception is rethrown (later ones are
 * reported), so the queue retries the job: a transient error such as a
 * deadlock never loses the trigger, and the retry plans only the steps
 * that are still missing.
 */
class EvaluateTrigger implements ShouldQueue
{
    use Queueable;

    /**
     * The width of `scheduled_actions.idempotency_key`; longer keys are hashed.
     */
    private const int MAX_IDEMPOTENCY_KEY_LENGTH = 191;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60];

    /**
     * @param  string  $triggerKey  The registered trigger that fired
     * @param  object  $event  The event, carrying ids only, or a `TriggerSubject` naming the subject directly
     * @param  string  $occurrence  A unique id of this firing, part of the idempotency key of steps relative to the trigger
     * @param  CarbonImmutable  $occurredAt  When the trigger fired (UTC); the `trigger` anchor
     * @param  bool  $anchoredStepsOnly  Re-plan only the steps relative to a declared anchor
     */
    public function __construct(
        public string $triggerKey,
        public object $event,
        public string $occurrence,
        public CarbonImmutable $occurredAt,
        public bool $anchoredStepsOnly = false,
    ) {
        $this->onQueue(QueueName::Automation->value);
        $this->afterCommit();
    }

    /**
     * @throws Throwable the first exception raised while planning a rule, after every rule was tried
     */
    public function handle(AutomationRegistry $registry, ModuleRegistry $modules, ActiveRules $activeRules, Clock $clock, OffsetSettings $offsetSettings): void
    {
        $module = $registry->triggerModule($this->triggerKey);

        if ($module === null || ! $modules->isEnabled($module)) {
            return;
        }

        $subject = $this->event instanceof TriggerSubject
            ? $this->event->resolve()
            : $registry->trigger($this->triggerKey)?->subject($this->event);

        if ($subject === null) {
            return;
        }

        $firstFailure = null;

        foreach ($activeRules->forTrigger($this->triggerKey) as $rule) {
            try {
                $this->planRule($rule, $subject, $registry, $modules, $clock, $offsetSettings);
            } catch (Throwable $exception) {
                if ($firstFailure === null) {
                    $firstFailure = $exception;
                } else {
                    report($exception);
                }
            }
        }

        if ($firstFailure !== null) {
            throw $firstFailure;
        }
    }

    private function planRule(AutomationRule $rule, Model $subject, AutomationRegistry $registry, ModuleRegistry $modules, Clock $clock, OffsetSettings $offsetSettings): void
    {
        $steps = $this->anchoredStepsOnly
            ? array_values(array_filter($rule->steps, fn (array $step): bool => isset($step['offset']) && ! StepOffset::fromArray($step['offset'])->isAnchoredOnTrigger()))
            : $rule->steps;

        if ($steps === [] && ! $this->anchoredStepsOnly) {
            return;
        }

        $context = $this->triggerContext();
        $conditions = $rule->conditions ?? [];
        $plannedKeys = [];

        if ($this->conditionsAllowPlanning($conditions, $subject, $context, $registry, $modules)) {
            foreach ($steps as $step) {
                $plannedKeys[] = $this->planStep($rule, $step, $subject, $context, $conditions, $registry, $clock, $offsetSettings);
            }

            $this->dispatchDueSteps($plannedKeys);
        }

        if ($this->anchoredStepsOnly) {
            ScheduledAction::cancel(ScheduledAction::query()
                ->where('rule_id', $rule->id)
                ->where('subject_type', $subject->getMorphClass())
                ->where('subject_id', $subject->getKey())
                ->whereNotNull('context->anchor')
                ->whereNotIn('idempotency_key', $plannedKeys));
        }
    }

    /**
     * Stores one step.
     *
     * @param  array{key: string, action: string, params: array<string, mixed>, offset?: array<string, mixed>, latest_only?: bool}  $step
     * @param  array{trigger: string, occurrence: string, occurred_at: string}  $context
     * @param  list<array{condition: string, params: array<string, mixed>}>  $conditions
     * @return string The step's idempotency key
     */
    private function planStep(AutomationRule $rule, array $step, Model $subject, array $context, array $conditions, AutomationRegistry $registry, Clock $clock, OffsetSettings $offsetSettings): string
    {
        $now = CarbonImmutable::now('UTC');
        $plan = $this->timing($step, $subject, $registry, $clock, $offsetSettings, $now);
        $subjectType = $subject->getMorphClass();
        $subjectId = $subject->getKey();
        $idempotencyKey = $this->idempotencyKey($rule->key, $step['key'], $subjectType, $subjectId, $plan['anchor_part']);
        $skipped = $plan['skip'] !== null;

        $stepContext = [...$context, 'conditions' => $conditions, 'params' => $step['params']];

        if (($step['latest_only'] ?? false) === true) {
            $stepContext['latest_only'] = true;
        }

        if ($plan['anchor'] !== null) {
            $stepContext['anchor'] = $plan['anchor'];
            $stepContext['anchor_at'] = $plan['anchor_at']?->toJSON();
        }

        $encodedContext = json_encode($stepContext, JSON_THROW_ON_ERROR);

        $row = [
            'rule_id' => $rule->id,
            'step' => $step['key'],
            'action' => $step['action'],
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'due_at' => $plan['due_at'],
            'status' => ($skipped ? ScheduledActionStatus::Skipped : ScheduledActionStatus::Pending)->value,
            'idempotency_key' => $idempotencyKey,
            'context' => $encodedContext,
            'attempts' => 0,
            'finished_at' => $skipped ? $now : null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if ($plan['skip'] !== null) {
            $this->storeSkipped($row, $plan['skip'], $now);

            return $idempotencyKey;
        }

        $inserted = ScheduledAction::query()->insertOrIgnore($row);

        if ($inserted === 0 && $this->anchoredStepsOnly) {
            ScheduledAction::query()
                ->where('idempotency_key', $idempotencyKey)
                ->where('status', ScheduledActionStatus::Cancelled)
                ->update([
                    'status' => ScheduledActionStatus::Pending,
                    'due_at' => $plan['due_at'],
                    'context' => $encodedContext,
                    'attempts' => 0,
                    'claimed_at' => null,
                    'claim_token' => null,
                    'cancel_requested_at' => null,
                    'finished_at' => null,
                    'updated_at' => $now,
                ]);

            ScheduledAction::query()
                ->where('idempotency_key', $idempotencyKey)
                ->where('status', ScheduledActionStatus::Running)
                ->update(['cancel_requested_at' => null]);
        }

        return $idempotencyKey;
    }

    /**
     * Dispatches the steps that are due already, in the order they were stored.
     *
     * @param  list<string>  $idempotencyKeys
     */
    private function dispatchDueSteps(array $idempotencyKeys): void
    {
        $now = CarbonImmutable::now('UTC');
        $due = fn (): Builder => ScheduledAction::query()
            ->where('status', ScheduledActionStatus::Pending)
            ->where('due_at', '<=', $now);

        foreach ($due()->whereIn('idempotency_key', $idempotencyKeys)->orderBy('id')->get(['id']) as $step) {
            RunScheduledAction::claimAndDispatch($step->id, $due());
        }
    }

    /**
     * When the step is due, the anchor part of its idempotency key, and why
     * it cannot be planned (null when it can).
     *
     * @param  array{key: string, action: string, params: array<string, mixed>, offset?: array<string, mixed>, latest_only?: bool}  $step
     * @return array{due_at: CarbonImmutable, anchor_part: string, anchor: string|null, anchor_at: CarbonImmutable|null, skip: string|null}
     */
    private function timing(array $step, Model $subject, AutomationRegistry $registry, Clock $clock, OffsetSettings $offsetSettings, CarbonImmutable $now): array
    {
        if (! isset($step['offset'])) {
            return ['due_at' => $now, 'anchor_part' => $this->occurrence, 'anchor' => null, 'anchor_at' => null, 'skip' => null];
        }

        $offset = StepOffset::fromArray($step['offset']);

        if ($offset->isAnchoredOnTrigger()) {
            $anchorAt = $this->occurredAt;
            $anchorPart = $this->occurrence;
        } else {
            $anchorAt = $registry->trigger($this->triggerKey)?->anchorTime($subject, $offset->anchor)?->utc();
            $anchorPart = $anchorAt === null ? "{$offset->anchor}@none:{$this->occurrence}" : "{$offset->anchor}@{$anchorAt->getTimestamp()}";
        }

        $anchor = $offset->isAnchoredOnTrigger() ? null : $offset->anchor;
        $skip = fn (string $reason): array => ['due_at' => $now, 'anchor_part' => $anchorPart, 'anchor' => $anchor, 'anchor_at' => $anchorAt, 'skip' => $reason];

        if ($anchorAt === null) {
            return $skip("The subject has no time for the anchor [{$offset->anchor}].");
        }

        $value = $offset->amount ?? $offsetSettings->value((string) $offset->setting);

        if ($value === null) {
            return $skip("The offset setting [{$offset->setting}] has no whole-number value.");
        }

        if ($value > $offset->unit->maxValue()) {
            return $skip("The offset of {$value} {$offset->unit->value} is more than the limit of {$offset->unit->maxValue()}.");
        }

        $dueAt = $offset->dueAt($anchorAt, $value, $clock);

        if ($offset->direction === OffsetDirection::Before) {
            $tooLate = match (true) {
                $dueAt->lessThan($this->occurredAt) => "The step was due at {$dueAt->toJSON()}, before the trigger fired.",
                $anchorAt->lessThanOrEqualTo($now) => "The anchor [{$offset->anchor}] at {$anchorAt->toJSON()} had passed before the step could be planned.",
                default => null,
            };

            if ($tooLate !== null) {
                return [...$skip($tooLate), 'due_at' => $dueAt];
            }
        }

        return ['due_at' => $dueAt, 'anchor_part' => $anchorPart, 'anchor' => $anchor, 'anchor_at' => $anchorAt, 'skip' => null];
    }

    /**
     * Stores a step that cannot be planned together with the run log row
     * saying why; a retried evaluation finds the step and writes nothing.
     *
     * @param  array<string, mixed>  $row  The `scheduled_actions` row
     */
    private function storeSkipped(array $row, string $reason, CarbonImmutable $now): void
    {
        DB::transaction(function () use ($row, $reason, $now): void {
            if (ScheduledAction::query()->insertOrIgnore($row) !== 1) {
                return;
            }

            AutomationRun::query()->create([
                'rule_id' => $row['rule_id'],
                'scheduled_action_id' => ScheduledAction::query()->where('idempotency_key', $row['idempotency_key'])->value('id'),
                'step' => $row['step'],
                'action' => $row['action'],
                'subject_type' => $row['subject_type'],
                'subject_id' => $row['subject_id'],
                'outcome' => RunOutcome::SkippedGuard,
                'message' => $reason,
                'duration_ms' => 0,
                'ran_at' => $now,
            ]);
        });
    }

    /**
     * Whether the steps should be planned: false only when a condition that
     * can be checked now fails.
     *
     * @param  list<array{condition: string, params: array<string, mixed>}>  $conditions
     * @param  array<string, mixed>  $context
     */
    private function conditionsAllowPlanning(array $conditions, Model $subject, array $context, AutomationRegistry $registry, ModuleRegistry $modules): bool
    {
        foreach ($conditions as $stored) {
            $condition = $registry->condition($stored['condition']);

            if ($condition === null || ! $modules->isEnabled($condition->module())) {
                continue;
            }

            try {
                if (! $condition->passes($subject, $stored['params'], $context)) {
                    return false;
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return true;
    }

    /**
     * @return array{trigger: string, occurrence: string, occurred_at: string}
     */
    private function triggerContext(): array
    {
        return [
            'trigger' => $this->triggerKey,
            'occurrence' => $this->occurrence,
            'occurred_at' => $this->occurredAt->toJSON(),
        ];
    }

    /**
     * `<rule key>:<step key>:<subject alias>:<subject id>:<anchor>` (DES-0008);
     * the anchor of a step relative to the trigger is the occurrence id, of
     * a step relative to a declared anchor `<anchor>@<unix time>`. Keys
     * longer than the column are replaced by their SHA-256 hash.
     */
    private function idempotencyKey(string $ruleKey, string $stepKey, string $subjectType, mixed $subjectId, string $anchorPart): string
    {
        $key = implode(':', [$ruleKey, $stepKey, $subjectType, is_scalar($subjectId) ? (string) $subjectId : '', $anchorPart]);

        return mb_strlen($key) > self::MAX_IDEMPOTENCY_KEY_LENGTH ? hash('sha256', $key) : $key;
    }
}
