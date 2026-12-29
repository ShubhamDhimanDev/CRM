<?php

namespace App\Modules\Contacts\Database\Factories;

use App\Models\User;
use App\Modules\Contacts\Models\Company;
use App\Modules\Platform\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * @var class-string<Company>
     */
    protected $model = Company::class;

    /**
     * Define the model's default state: a named company with an address,
     * without terms of its own, owned by nobody.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'email' => fake()->unique()->safeEmail(),
            'address_line1' => fake()->streetAddress(),
            'locality' => fake()->city(),
            'postcode' => fake()->numerify('####'),
            'country_code' => 'AU',
            'owner_id' => null,
            'team_id' => null,
        ];
    }

    /**
     * Owned by the user, in the given team (or none).
     */
    public function ownedBy(User $user, ?Team $team = null): static
    {
        return $this->state(fn (): array => ['owner_id' => $user->id, 'team_id' => $team?->id]);
    }
}
