<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Data\StageDefinition;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a pipeline with its stages (DES-0007 "Pipelines", K13): at least
 * one open stage and exactly one won and one lost stage, which sort last.
 * Without stages it starts with New, Won and Lost. The first pipeline
 * becomes the default; a new one goes last. Pipeline and stages are
 * audited through `RecordsAudit`. The caller authorises
 * `pipelines.pipeline.update`; packs call it with a null actor.
 */
class CreatePipeline
{
    public function __construct(
        private readonly PipelineKeys $keys,
        private readonly StageRules $rules,
    ) {}

    /**
     * @param  list<StageDefinition>  $stages  Empty for the starting stages
     *
     * @throws ValidationException keyed `name`, `key` or `stages`
     */
    public function handle(?User $actor, string $name, array $stages = [], ?string $key = null): Pipeline
    {
        $name = $this->rules->name($name);
        $stages = $stages === [] ? StageDefinition::starting() : $stages;
        $this->assertShape($stages);

        return DB::transaction(function () use ($name, $stages, $key): Pipeline {
            Pipeline::query()->lockForUpdate()->get(['id']);

            $pipeline = new Pipeline([
                'key' => $this->keys->keyFor($key, $name, fn (string $candidate): bool => Pipeline::query()->where('key', $candidate)->exists(), 'pipeline'),
                'name' => $name,
                'position' => (int) Pipeline::query()->max('position') + 1,
                'is_default' => ! Pipeline::query()->where('is_default', true)->exists(),
            ]);
            $pipeline->save();

            $stageKeys = [];

            foreach ($stages as $index => $definition) {
                $stageName = $this->rules->name($definition->name);
                $stage = new PipelineStage([
                    'pipeline_id' => $pipeline->id,
                    'key' => $this->keys->keyFor(
                        $definition->key,
                        $stageName,
                        fn (string $candidate): bool => in_array($candidate, $stageKeys, true),
                        'stage',
                        "stages.{$index}.key",
                    ),
                    'name' => $stageName,
                    'type' => $definition->type,
                    'purpose' => $this->rules->purpose($definition->purpose, $definition->type, $pipeline),
                    'position' => $index + 1,
                    'required_fields' => $this->rules->requiredFields($definition->requiredFields) ?: null,
                ]);
                $stage->save();
                $stageKeys[] = $stage->key;
            }

            $this->rules->renumber($pipeline);

            return $pipeline->refresh();
        });
    }

    /**
     * @param  list<StageDefinition>  $stages
     *
     * @throws ValidationException keyed `stages`
     */
    private function assertShape(array $stages): void
    {
        $count = fn (StageType $type): int => count(array_filter($stages, fn (StageDefinition $stage): bool => $stage->type === $type));

        if ($count(StageType::Open) < 1 || $count(StageType::Won) !== 1 || $count(StageType::Lost) !== 1) {
            throw ValidationException::withMessages(['stages' => __('A pipeline needs at least one open stage and exactly one won and one lost stage.')]);
        }
    }
}
