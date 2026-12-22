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
 * Adds an open stage to a pipeline, after its other open stages and before
 * won and lost (DES-0007 "Pipelines"); a pipeline has exactly one won and
 * one lost stage, so those cannot be added. The key comes from the name
 * and never changes. Audited through `RecordsAudit`. The caller authorises
 * `pipelines.pipeline.update`.
 */
class CreateStage
{
    public function __construct(
        private readonly PipelineKeys $keys,
        private readonly StageRules $rules,
    ) {}

    /**
     * @throws ValidationException keyed `name`, `type`, `key`, `purpose` or `required_fields`
     */
    public function handle(?User $actor, Pipeline $pipeline, StageDefinition $definition): PipelineStage
    {
        if ($definition->type !== StageType::Open) {
            throw ValidationException::withMessages(['type' => __('A pipeline has exactly one won and one lost stage; add open stages only.')]);
        }

        $name = $this->rules->name($definition->name);

        return DB::transaction(function () use ($pipeline, $definition, $name): PipelineStage {
            $pipeline = Pipeline::query()->lockForUpdate()->findOrFail($pipeline->id);

            $stage = new PipelineStage([
                'pipeline_id' => $pipeline->id,
                'key' => $this->keys->keyFor(
                    $definition->key,
                    $name,
                    fn (string $candidate): bool => PipelineStage::query()->where('pipeline_id', $pipeline->id)->where('key', $candidate)->exists(),
                    'stage',
                ),
                'name' => $name,
                'type' => StageType::Open,
                'purpose' => $this->rules->purpose($definition->purpose, StageType::Open, $pipeline),
                'position' => (int) PipelineStage::query()->where('pipeline_id', $pipeline->id)->max('position') + 1,
                'required_fields' => $this->rules->requiredFields($definition->requiredFields) ?: null,
            ]);
            $stage->save();

            $openIds = PipelineStage::query()
                ->where('pipeline_id', $pipeline->id)
                ->where('type', StageType::Open)
                ->whereKeyNot($stage->id)
                ->orderBy('position')
                ->orderBy('id')
                ->get(['id'])
                ->map(fn (PipelineStage $open): int => $open->id)
                ->values()
                ->all();
            $this->rules->renumber($pipeline, [...$openIds, $stage->id]);

            return $stage->refresh();
        });
    }
}
