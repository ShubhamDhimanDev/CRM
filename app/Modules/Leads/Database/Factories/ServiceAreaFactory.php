<?php

namespace App\Modules\Leads\Database\Factories;

use App\Modules\Leads\Models\ServiceArea;
use App\Modules\Leads\Models\ServiceAreaLocation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Service areas for tests and demo data. Real rows come from the admin
 * page.
 *
 * @extends Factory<ServiceArea>
 */
class ServiceAreaFactory extends Factory
{
    /**
     * @var class-string<ServiceArea>
     */
    protected $model = ServiceArea::class;

    /**
     * Define the model's default state: an active zone with no
     * locations.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->word()).' zone';

        return [
            'key' => Str::slug($name, '_'),
            'name' => $name,
            'archived_at' => null,
        ];
    }

    /**
     * Covering these postcodes (stored trimmed and upper-cased).
     *
     * @param  list<string>  $postcodes
     */
    public function withPostcodes(array $postcodes): static
    {
        return $this->afterCreating(function (ServiceArea $area) use ($postcodes): void {
            foreach ($postcodes as $postcode) {
                ServiceAreaLocation::factory()->for($area)->create(['postcode' => mb_strtoupper(trim($postcode))]);
            }
        });
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }
}
