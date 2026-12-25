<?php

namespace App\Modules\Pipelines\Actions;

use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use Illuminate\Validation\ValidationException;

/**
 * Where a deal may go (DES-0007 "Deal lifecycle"): an active pipeline and an
 * open stage of it that is not archived, or its won or lost stage. An open
 * stage is read with a shared lock, so it cannot be archived while a deal
 * enters it.
 */
class DealPlacement
{
    /**
     * @param  int|null  $id  Null means the default pipeline
     *
     * @throws ValidationException keyed `pipeline_id`
     */
    public function pipeline(?int $id): Pipeline
    {
        $pipeline = $id === null
            ? Pipeline::query()->where('is_default', true)->first()
            : Pipeline::query()->find($id);

        if ($pipeline === null || $pipeline->isArchived()) {
            throw ValidationException::withMessages(['pipeline_id' => $id === null
                ? __('There is no default pipeline. An admin creates one in the pipeline settings.')
                : __('Choose an active pipeline.')]);
        }

        return $pipeline;
    }

    /**
     * @param  int|null  $id  Null means the pipeline's first open stage
     *
     * @throws ValidationException keyed `stage_id`
     */
    public function openStage(int $pipelineId, ?int $id): PipelineStage
    {
        $stage = PipelineStage::query()
            ->where('pipeline_id', $pipelineId)
            ->where('type', StageType::Open)
            ->whereNull('archived_at')
            ->when($id !== null, fn ($query) => $query->whereKey($id))
            ->orderBy('position')
            ->orderBy('id')
            ->sharedLock()
            ->first();

        if ($stage === null) {
            throw ValidationException::withMessages(['stage_id' => __('Choose an open stage of the pipeline.')]);
        }

        return $stage;
    }

    /**
     * The pipeline's won or lost stage. A pipeline always has exactly one of
     * each (`CreatePipeline`), and neither can be archived.
     */
    public function closedStage(int $pipelineId, StageType $type): PipelineStage
    {
        return PipelineStage::query()
            ->where('pipeline_id', $pipelineId)
            ->where('type', $type)
            ->firstOrFail();
    }
}
