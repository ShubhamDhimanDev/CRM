<?php

namespace App\Modules\Platform\Database\Factories;

use App\Models\User;
use App\Modules\Platform\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Teams for tests and local seeding. Real teams are created and changed by
 * the Platform team Actions (`CreateTeam`, `UpdateTeam`, `MoveTeam`,
 * `ArchiveTeam`).
 *
 * @extends Factory<Team>
 */
class TeamFactory extends Factory
{
    /**
     * @var class-string<Team>
     */
    protected $model = Team::class;

    /**
     * Define the model's default state: an active root team.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => mb_substr(fake()->unique()->city(), 0, 100),
            'type' => 'team',
            'parent_id' => null,
            'archived_at' => null,
        ];
    }

    /**
     * A team under the given parent.
     */
    public function childOf(Team $parent): static
    {
        return $this->state(fn (array $attributes): array => [
            'parent_id' => $parent->id,
        ]);
    }

    /**
     * An admin-defined team type label, for example `branch` or `region`.
     */
    public function ofType(string $type): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => $type,
        ]);
    }

    /**
     * An archived team.
     */
    public function archived(): static
    {
        return $this->state(fn (array $attributes): array => [
            'archived_at' => now(),
        ]);
    }

    /**
     * Adds the given users as members; the team becomes the primary team of
     * those who have none.
     *
     * @param  iterable<User>  $users
     */
    public function withMembers(iterable $users): static
    {
        return $this->afterCreating(function (Team $team) use ($users): void {
            foreach ($users as $user) {
                $team->members()->attach($user->id);

                if ($user->primary_team_id === null) {
                    $user->forceFill(['primary_team_id' => $team->id])->save();
                }
            }
        });
    }
}
