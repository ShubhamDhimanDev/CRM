<?php

namespace App\Modules\Automation\Database\Factories;

use App\Modules\Automation\Models\AutomationSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Recurring trigger schedules for tests. Real rows are created by `automation:sweep` only.
 *
 * @extends Factory<AutomationSchedule>
 */
class AutomationScheduleFactory extends Factory
{
    /**
     * @var class-string<AutomationSchedule>
     */
    protected $model = AutomationSchedule::class;

    /**
     * Define the model's default state: a placeholder trigger due in an hour, never run.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'trigger' => 'automation.'.fake()->unique()->regexify('[a-z]{12}'),
            'next_run_at' => now()->addHour(),
            'last_run_at' => null,
        ];
    }

    /**
     * For the given trigger key.
     */
    public function forTrigger(string $trigger): static
    {
        return $this->state(fn (): array => ['trigger' => $trigger]);
    }

    /**
     * Due at the given time (default: a minute ago).
     */
    public function dueAt(mixed $time = null): static
    {
        return $this->state(fn (): array => ['next_run_at' => $time ?? now()->subMinute()]);
    }
}
