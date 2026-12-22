<?php

namespace App\Modules\Pipelines\Database\Factories;

use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Pipelines for tests and demo data. Real rows are written by Pipelines'
 * Actions and the `pipelines` pack section.
 *
 * @extends Factory<Pipeline>
 */
class PipelineFactory extends Factory
{
    /**
     * @var class-string<Pipeline>
     */
    protected $model = Pipeline::class;

    /**
     * Define the model's default state: an active pipeline with no stages.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->word().' '.fake()->word());

        return [
            'key' => Str::slug($name, '_'),
            'name' => $name,
            'position' => 0,
            'is_default' => false,
            'archived_at' => null,
        ];
    }

    public function default(): static
    {
        return $this->state(fn (): array => ['is_default' => true]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }

    /**
     * With the usual stages: two open ones, then won and lost.
     */
    public function withStages(): static
    {
        return $this->afterCreating(function (Pipeline $pipeline): void {
            foreach ([['new', 'New', StageType::Open], ['contacted', 'Contacted', StageType::Open], ['won', 'Won', StageType::Won], ['lost', 'Lost', StageType::Lost]] as $position => [$key, $name, $type]) {
                PipelineStage::factory()->for($pipeline)->create([
                    'key' => $key,
                    'name' => $name,
                    'type' => $type,
                    'position' => $position,
                ]);
            }
        });
    }
}
