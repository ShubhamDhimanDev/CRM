<?php

namespace App\Modules\Leads\Database\Factories;

use App\Models\User;
use App\Modules\Leads\Enums\AssignmentStrategy;
use App\Modules\Leads\Models\AssignmentRule;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Assignment rules for tests. Real rows come from the admin page.
 *
 * @extends Factory<AssignmentRule>
 */
class AssignmentRuleFactory extends Factory
{
    /**
     * @var class-string<AssignmentRule>
     */
    protected $model = AssignmentRule::class;

    /**
     * Define the model's default state: an active round-robin rule
     * that matches every lead and has no users yet.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->word()).' rule';

        return [
            'key' => Str::slug($name, '_'),
            'name' => $name,
            'position' => 0,
            'conditions' => [],
            'strategy' => AssignmentStrategy::RoundRobin,
            'team_id' => null,
            'last_assigned_user_id' => null,
            'is_active' => true,
            'archived_at' => null,
        ];
    }

    /**
     * Handing leads to these users, in this order.
     *
     * @param  list<User>  $users
     */
    public function rotating(array $users): static
    {
        return $this->afterCreating(function (AssignmentRule $rule) use ($users): void {
            foreach ($users as $position => $user) {
                $rule->users()->attach($user->id, ['position' => $position]);
            }
        });
    }

    /**
     * Always the one user.
     */
    public function fixed(User $user): static
    {
        return $this->state(fn (): array => ['strategy' => AssignmentStrategy::Fixed])->rotating([$user]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
