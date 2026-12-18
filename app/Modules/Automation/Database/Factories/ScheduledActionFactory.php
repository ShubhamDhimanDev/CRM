<?php

namespace App\Modules\Automation\Database\Factories;

use App\Models\User;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\ScheduledAction;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Scheduled rule steps for tests. Real rows are planned by Automation's jobs only.
 *
 * @extends Factory<ScheduledAction>
 */
class ScheduledActionFactory extends Factory
{
    /**
     * @var class-string<ScheduledAction>
     */
    protected $model = ScheduledAction::class;

    /**
     * Define the model's default state: the first step of a rule, due now, for a user subject.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rule_id' => AutomationRule::factory(),
            'step' => 'step_1',
            'action' => 'automation.example_action',
            'subject_type' => 'platform.user',
            'subject_id' => User::factory(),
            'due_at' => now(),
            'status' => ScheduledActionStatus::Pending,
            'idempotency_key' => (string) Str::uuid(),
            'context' => ['trigger' => 'automation.example_trigger', 'occurrence' => (string) Str::uuid(), 'occurred_at' => now()->toJSON(), 'conditions' => [], 'params' => []],
            'attempts' => 0,
        ];
    }

    /**
     * The given step of the rule, with the rule's trigger, conditions and step parameters as the snapshot.
     */
    public function forRule(AutomationRule $rule, string $step = 'step_1'): static
    {
        return $this->state(fn (array $attributes): array => [
            'rule_id' => $rule->id,
            'step' => $step,
            'action' => $rule->step($step)['action'] ?? $attributes['action'],
            'context' => [
                ...$attributes['context'],
                'trigger' => $rule->trigger,
                'conditions' => $rule->conditions ?? [],
                'params' => $rule->step($step)['params'] ?? [],
            ],
        ]);
    }

    /**
     * About the given subject.
     */
    public function forSubject(Model $subject): static
    {
        return $this->state(fn (): array => [
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
        ]);
    }

    /**
     * Claimed and pushed to the queue, after the given number of attempts.
     */
    public function queued(int $attempts = 0): static
    {
        return $this->state(fn (): array => [
            'status' => ScheduledActionStatus::Queued,
            'claimed_at' => now(),
            'attempts' => $attempts,
        ]);
    }
}
