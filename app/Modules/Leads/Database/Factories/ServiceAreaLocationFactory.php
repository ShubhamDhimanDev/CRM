<?php

namespace App\Modules\Leads\Database\Factories;

use App\Modules\Leads\Models\ServiceArea;
use App\Modules\Leads\Models\ServiceAreaLocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Service area locations for tests. Real rows are replaced as a set by
 * the admin page.
 *
 * @extends Factory<ServiceAreaLocation>
 */
class ServiceAreaLocationFactory extends Factory
{
    /**
     * @var class-string<ServiceAreaLocation>
     */
    protected $model = ServiceAreaLocation::class;

    /**
     * Define the model's default state: a postcode of a new
     * area.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_area_id' => ServiceArea::factory(),
            'postcode' => fake()->numerify('####'),
            'locality_normalized' => null,
        ];
    }

    /**
     * A locality instead of a postcode (stored trimmed and lower-cased).
     */
    public function locality(string $locality): static
    {
        return $this->state(fn (): array => ['postcode' => null, 'locality_normalized' => mb_strtolower(trim($locality))]);
    }
}
