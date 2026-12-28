<?php

namespace App\Modules\Scheduling\Database\Factories;

use App\Modules\Scheduling\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    /**
     * @var class-string<Vehicle>
     */
    protected $model = Vehicle::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['name' => fake()->unique()->numerify('Van ###'), 'registration' => fake()->bothify('???##?'), 'is_active' => true];
    }
}
