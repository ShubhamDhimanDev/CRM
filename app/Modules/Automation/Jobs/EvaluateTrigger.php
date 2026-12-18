<?php

namespace App\Modules\Automation\Jobs;

use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Automation\Queries\ActiveRules;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Enums\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Plans the steps of every runnable rule of a trigger occurrence (DES-0008
 * "Rule evaluation"), on the `automation` queue.
 *
 * 1. Nothing happens while the trigger's module is disabled, or when the
 *    trigger is no longer registered or its subject is gone.
 * 2. Each runnable rule of the trigger is checked against its conditions;
 *    a condition that cannot be checked now (its module is disabled or it
 *    throws) does not stop planning: the run-time check decides and logs.
 * 3. Each step becomes one `scheduled_actions` row, inserted with
 *    `insertOrIgnore` on its idempotency key, so a retried job plans
 *    nothing new (N4). Steps carry a snapshot of the rule's conditions and
 *    the step's parameters.
 * 4. Due steps (every step until timed steps arrive, TASK-0038) are
 *    claimed (`pending` -> `queued`) and dispatched as `RunScheduledAction`,
 *    each its own job, so one failing step never affects another.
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
     * @param  object  $event  The event, carrying ids only
     * @param  string  $occurrence  A unique id of this firing, part of every step's idempotency key
     * @param  CarbonImmutable  $occurredAt  When the trigger fired (UTC)
     */
    public function __construct(
        public string $triggerKey,
        public object $event,
        public string $occurrence,
        public CarbonImmutable $occurredAt,
    ) {
        $this->onQueue(QueueName::Automation->value);
        $this->afterCommit();
    }

    /**
     * @throws Throwable the first exception raised while planning a rule, after every rule was tried
     */
    public function handle(AutomationRegistry $registry, ModuleRegistry $modules, ActiveRules $activeRules): void
    {
        $trigger = $registry->trigger($this->triggerKey);

        if ($trigger === null || ! $modules->isEnabled($trigger->module())) {
            return;
        }

        $subject = $trigger->subject($this->event);

        if ($subject === null) {
            return;
        }

        $firstFailure = null;

        foreach ($activeRules->forTrigger($this->triggerKey) as $rule) {
            try {
                $this->planRule($rule, $subject, $registry, $modules);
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

    private function planRule(AutomationRule $rule, Model $subject, AutomationRegistry $registry, ModuleRegistry $modules): void
    {
        $context = $this->triggerContext();
        $conditions = $rule->conditions ?? [];

        if (! $this->conditionsAllowPlanning($conditions, $subject, $context, $registry, $modules)) {
            return;
        }

        $subjectType = $subject->getMorphClass();
        $subjectId = $subject->getKey();
        $now = CarbonImmutable::now('UTC');

        foreach ($rule->steps as $step) {
            $idempotencyKey = $this->idempotencyKey($rule->key, $step['key'], $subjectType, $subjectId);

            ScheduledAction::query()->insertOrIgnore([
                'rule_id' => $rule->id,
                'step' => $step['key'],
                'action' => $step['action'],
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'due_at' => $now,
                'status' => ScheduledActionStatus::Pending->value,
                'idempotency_key' => $idempotencyKey,
                'context' => json_encode([...$context, 'conditions' => $conditions, 'params' => $step['params']], JSON_THROW_ON_ERROR),
                'attempts' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $scheduledActionId = ScheduledAction::query()->where('idempotency_key', $idempotencyKey)->value('id');

            if (! is_int($scheduledActionId)) {
                continue;
            }

            $claimed = ScheduledAction::query()
                ->whereKey($scheduledActionId)
                ->where('status', ScheduledActionStatus::Pending)
                ->where('due_at', '<=', $now)
                ->update(['status' => ScheduledActionStatus::Queued, 'claimed_at' => $now]);

            if ($claimed === 1) {
                RunScheduledAction::dispatch($scheduledActionId);
            }
        }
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
     * the anchor of a step relative to the trigger is the occurrence id.
     * Keys longer than the column are replaced by their SHA-256 hash.
     */
    private function idempotencyKey(string $ruleKey, string $stepKey, string $subjectType, mixed $subjectId): string
    {
        $key = implode(':', [$ruleKey, $stepKey, $subjectType, is_scalar($subjectId) ? (string) $subjectId : '', $this->occurrence]);

        return mb_strlen($key) > self::MAX_IDEMPOTENCY_KEY_LENGTH ? hash('sha256', $key) : $key;
    }
}
