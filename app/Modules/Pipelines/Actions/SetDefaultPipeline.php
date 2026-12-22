<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Models\Pipeline;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Makes a pipeline the default, the one new deals go to when nothing else
 * decides (DES-0007): exactly one pipeline is the default, and an archived
 * one cannot be. Both changes are audited through `RecordsAudit`. The
 * caller authorises `pipelines.pipeline.update`.
 */
class SetDefaultPipeline
{
    /**
     * @throws ValidationException keyed `pipeline`
     */
    public function handle(?User $actor, Pipeline $pipeline): Pipeline
    {
        return DB::transaction(function () use ($pipeline): Pipeline {
            $pipelines = Pipeline::query()->lockForUpdate()->get();
            $pipeline = $pipelines->firstOrFail(fn (Pipeline $candidate): bool => $candidate->id === $pipeline->id);

            if ($pipeline->isArchived()) {
                throw ValidationException::withMessages(['pipeline' => __('An archived pipeline cannot be the default.')]);
            }

            foreach ($pipelines as $other) {
                if ($other->is_default && $other->id !== $pipeline->id) {
                    $other->is_default = false;
                    $other->save();
                }
            }

            $pipeline->is_default = true;
            $pipeline->save();

            return $pipeline;
        });
    }
}
