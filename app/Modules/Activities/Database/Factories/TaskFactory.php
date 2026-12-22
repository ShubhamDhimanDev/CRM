<?php

namespace App\Modules\Activities\Database\Factories;

use App\Models\User;
use App\Modules\Activities\Enums\TaskStatus;
use App\Modules\Activities\Models\Task;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * Tasks for tests and demo data. Real rows are written by Activities'
 * Actions and automation steps.
 *
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * @var class-string<Task>
     */
    protected $model = Task::class;

    /**
     * Define the model's default state: an open call task for a new
     * user, due tomorrow at a set time.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'type' => 'call',
            'description' => null,
            'due_at' => now()->addDay(),
            'due_has_time' => true,
            'status' => TaskStatus::Open,
            'owner_id' => User::factory(),
            'team_id' => null,
        ];
    }

    /**
     * About the record (usually a deal), in its team, with its contact:
     * the record itself when it is a contact, else its `contact_id`.
     */
    public function about(Model $record): static
    {
        return $this->state(fn (): array => [
            'context_type' => $record->getMorphClass(),
            'context_id' => $record->getKey(),
            'contact_id' => $record instanceof Contact ? $record->id : $record->getAttribute('contact_id'),
            'team_id' => $record->getAttribute('team_id'),
        ]);
    }

    public function ownedBy(User $user, ?Team $team = null): static
    {
        return $this->state(fn (): array => ['owner_id' => $user->id, 'team_id' => $team?->id]);
    }

    public function overdue(): static
    {
        return $this->state(fn (): array => ['due_at' => now()->subHour(), 'status' => TaskStatus::Open]);
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => TaskStatus::Completed,
            'completed_at' => now(),
            'completed_by' => fn (array $attributes): mixed => $attributes['owner_id'],
        ]);
    }

    /**
     * Created by an automation step, with its idempotency key (K16).
     */
    public function fromAutomation(string $origin, string $originRef): static
    {
        return $this->state(fn (): array => ['origin' => $origin, 'origin_ref' => $originRef]);
    }
}
