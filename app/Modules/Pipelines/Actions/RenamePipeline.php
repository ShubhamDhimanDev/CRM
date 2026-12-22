<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Models\Pipeline;
use Illuminate\Validation\ValidationException;

/**
 * Renames a pipeline; its key never changes (DES-0007). Audited through
 * `RecordsAudit`. The caller authorises `pipelines.pipeline.update`.
 */
class RenamePipeline
{
    public function __construct(private readonly StageRules $rules) {}

    /**
     * @throws ValidationException keyed `name`
     */
    public function handle(?User $actor, Pipeline $pipeline, string $name): Pipeline
    {
        $pipeline->name = $this->rules->name($name);
        $pipeline->save();

        return $pipeline;
    }
}
