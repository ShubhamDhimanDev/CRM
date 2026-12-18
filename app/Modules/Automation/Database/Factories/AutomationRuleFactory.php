<?php

namespace App\Modules\Automation\Database\Factories;

use App\Models\User;
use App\Modules\Automation\Models\AutomationRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Automation rules for tests and local seeding. Real rules are saved by
 * `Actions\SaveAutomationRule` (validated against the registry) or seeded
 * by packs. The default trigger and action keys are placeholders: tests
 * set the keys they register.
 *
 * @extends Factory<AutomationRule>
 */
class AutomationRuleFactory extends Factory
{
    /**
     * @var class-string<AutomationRule>
     */
    protected $model = AutomationRule::class;

    /**
     * Define the model's default state: an active rule seeded by a pack, with one step.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => 'automation.'.fake()->unique()->regexify('[a-z]{12}'),
            'name' => fake()->sentence(3),
            'description' => null,
            'trigger' => 'automation.example_trigger',
            'conditions' => [],
            'steps' => [['key' => 'run', 'action' => 'automation.example_action', 'params' => []]],
            'is_active' => true,
            'archived_at' => null,
            'updated_by' => null,
        ];
    }

    /**
     * Fired by the given trigger.
     */
    public function forTrigger(string $trigger): static
    {
        return $this->state(fn (): array => ['trigger' => $trigger]);
    }

    /**
     * With the given conditions.
     *
     * @param  list<array{condition: string, params: array<string, mixed>}>  $conditions
     */
    public function withConditions(array $conditions): static
    {
        return $this->state(fn (): array => ['conditions' => $conditions]);
    }

    /**
     * With one step per action key, keyed `step_1`, `step_2`, ...
     *
     * @param  array<int, string>|array<string, array<string, mixed>>  $actions  Action keys, or action keys mapped to their parameters
     */
    public function withSteps(array $actions): static
    {
        $steps = [];

        foreach ($actions as $action => $params) {
            [$action, $params] = is_string($params) ? [$params, []] : [(string) $action, $params];
            $steps[] = ['key' => 'step_'.(count($steps) + 1), 'action' => $action, 'params' => $params];
        }

        return $this->state(fn (): array => ['steps' => $steps]);
    }

    /**
     * Switched off.
     */
    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    /**
     * Archived.
     */
    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }

    /**
     * Saved by a user from the admin page.
     */
    public function updatedBy(?User $user = null): static
    {
        return $this->state(fn (): array => ['updated_by' => $user ?? User::factory()]);
    }
}
