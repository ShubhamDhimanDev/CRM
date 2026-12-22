<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes a stage's name, purpose and required fields (DES-0007); its key
 * and type never change. Audited through `RecordsAudit` (changed columns
 * only). The caller authorises `pipelines.pipeline.update`.
 */
class UpdateStage
{
    public function __construct(private readonly StageRules $rules) {}

    /**
     * @param  list<string>  $requiredFields
     *
     * @throws ValidationException keyed `name`, `purpose` or `required_fields`
     */
    public function handle(?User $actor, PipelineStage $stage, string $name, ?string $purpose, array $requiredFields): PipelineStage
    {
        $name = $this->rules->name($name);

        return DB::transaction(function () use ($stage, $name, $purpose, $requiredFields): PipelineStage {
            $pipeline = Pipeline::query()->lockForUpdate()->findOrFail($stage->pipeline_id);
            $stage = PipelineStage::query()->findOrFail($stage->id);

            $stage->name = $name;
            $stage->purpose = $this->rules->purpose($purpose, $stage->type, $pipeline, $stage);
            $stage->required_fields = $this->rules->requiredFields($requiredFields) ?: null;
            $stage->save();

            return $stage;
        });
    }
}
