<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Puts a pipeline's active open stages in the given order (DES-0007, #22);
 * archived open stages follow them and won and lost always sort last.
 * Recorded as one audit entry, `pipelines.stage.reordered`, on the
 * pipeline with the stage keys before and after. The caller authorises
 * `pipelines.pipeline.update`.
 */
class ReorderStages
{
    public function __construct(
        private readonly StageRules $rules,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  list<int>  $ids  Every active open stage's id, once
     *
     * @throws ValidationException keyed `order`
     */
    public function handle(?User $actor, Pipeline $pipeline, array $ids): void
    {
        DB::transaction(function () use ($actor, $pipeline, $ids): void {
            $pipeline = Pipeline::query()->lockForUpdate()->findOrFail($pipeline->id);
            $open = PipelineStage::query()
                ->where('pipeline_id', $pipeline->id)
                ->where('type', StageType::Open)
                ->orderBy('position')
                ->orderBy('id')
                ->get(['id', 'archived_at']);
            $activeIds = $open->whereNull('archived_at')->pluck('id')->all();

            if (count($ids) !== count(array_unique($ids)) || array_diff($activeIds, $ids) !== [] || array_diff($ids, $activeIds) !== []) {
                throw ValidationException::withMessages(['order' => __('The order must list every active open stage of this pipeline once.')]);
            }

            $before = $this->rules->keysInOrder($pipeline);
            $this->rules->renumber($pipeline, [...$ids, ...$open->whereNotNull('archived_at')->map(fn (PipelineStage $archived): int => $archived->id)->values()->all()]);
            $after = $this->rules->keysInOrder($pipeline);

            if ($before !== $after) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'pipelines.stage.reordered',
                    subject: $pipeline,
                    subjectLabel: $pipeline->name,
                    before: ['order' => $before],
                    after: ['order' => $after],
                    actorId: $actor?->id,
                ));
            }
        });
    }
}
