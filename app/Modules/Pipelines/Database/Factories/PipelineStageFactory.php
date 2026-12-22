<?php

namespace App\Modules\Pipelines\Database\Factories;

use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Pipeline stages for tests and demo data. Real rows are written by
 * Pipelines' Actions, which keep the type rules (one won, one lost).
 *
 * @extends Factory<PipelineStage>
 */
class PipelineStageFactory extends Factory
{
    /**
     * @var class-string<PipelineStage>
     */
    protected $model = PipelineStage::class;

    /**
     * Define the model's default state: an open stage of a new pipeline.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->word().' '.fake()->word());

        return [
            'pipeline_id' => Pipeline::factory(),
            'key' => Str::slug($name, '_'),
            'name' => $name,
            'type' => StageType::Open,
            'purpose' => null,
            'position' => 0,
            'required_fields' => null,
            'archived_at' => null,
        ];
    }

    public function won(): static
    {
        return $this->state(fn (): array => ['key' => 'won', 'name' => 'Won', 'type' => StageType::Won, 'position' => 100]);
    }

    public function lost(): static
    {
        return $this->state(fn (): array => ['key' => 'lost', 'name' => 'Lost', 'type' => StageType::Lost, 'position' => 101]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }

    /**
     * Entering the stage needs these fields: `value` or `cf.<key>`.
     *
     * @param  list<string>  $fields
     */
    public function requiring(array $fields): static
    {
        return $this->state(fn (): array => ['required_fields' => $fields]);
    }
}
