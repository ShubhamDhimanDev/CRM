<?php

namespace App\Modules\Automation\Database\Factories;

use App\Modules\Automation\Enums\RunOutcome;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\AutomationRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Run log rows for tests. Real rows are written by `Jobs\RunScheduledAction` only.
 *
 * @extends Factory<AutomationRun>
 */
class AutomationRunFactory extends Factory
{
    /**
     * @var class-string<AutomationRun>
     */
    protected $model = AutomationRun::class;

    /**
     * Define the model's default state: a successful run of a rule's first step.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rule_id' => AutomationRule::factory(),
            'scheduled_action_id' => null,
            'step' => 'step_1',
            'action' => 'automation.example_action',
            'subject_type' => null,
            'subject_id' => null,
            'outcome' => RunOutcome::Succeeded,
            'message' => null,
            'duration_ms' => fake()->numberBetween(1, 500),
            'ran_at' => now(),
        ];
    }

    /**
     * A failed attempt with the given message.
     */
    public function failed(string $message = 'RuntimeException: The provider did not answer.'): static
    {
        return $this->state(fn (): array => [
            'outcome' => RunOutcome::Failed,
            'message' => $message,
        ]);
    }
}
