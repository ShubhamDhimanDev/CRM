<?php

namespace App\Modules\Leads\Database\Factories;

use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Models\LeadSource;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Lead sources for tests and demo data. Real rows come from the
 * `lead_sources` pack section and the form sources admin.
 *
 * @extends Factory<LeadSource>
 */
class LeadSourceFactory extends Factory
{
    /**
     * @var class-string<LeadSource>
     */
    protected $model = LeadSource::class;

    /**
     * Define the model's default state: an active website form
     * with a key and a small field map, sending leads to the default pipeline.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->word()).' form';

        return [
            'key' => Str::slug($name, '_'),
            'name' => $name,
            'type' => SourceType::Form,
            'public_key' => Str::random(40),
            'pipeline_id' => null,
            'field_map' => ['name' => 'contact.first_name', 'email' => 'contact.email', 'phone' => 'contact.phone', 'message' => 'message'],
            'options' => [],
            'is_active' => true,
            'archived_at' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }

    /**
     * The `manual` source every install has (K18).
     */
    public function manual(): static
    {
        return $this->state(fn (): array => ['key' => 'manual', 'name' => 'Manual entry', 'type' => SourceType::Manual, 'public_key' => null, 'field_map' => null]);
    }

    /**
     * The `import` source every install has (K18).
     */
    public function import(): static
    {
        return $this->state(fn (): array => ['key' => 'import', 'name' => 'Import', 'type' => SourceType::Import, 'public_key' => null, 'field_map' => null]);
    }

    public function adPlatform(): static
    {
        return $this->state(fn (): array => ['type' => SourceType::AdPlatform, 'public_key' => null]);
    }
}
