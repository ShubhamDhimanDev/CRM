<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Puts the active pipelines in the given order (DES-0007); archived ones
 * follow in their current order. Recorded as one audit entry,
 * `pipelines.pipeline.reordered`, with the keys before and after. The
 * caller authorises `pipelines.pipeline.update`.
 */
class ReorderPipelines
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    /**
     * @param  list<int>  $ids  Every active pipeline's id, once
     *
     * @throws ValidationException keyed `order`
     */
    public function handle(?User $actor, array $ids): void
    {
        DB::transaction(function () use ($actor, $ids): void {
            $pipelines = Pipeline::query()->lockForUpdate()->orderBy('position')->orderBy('id')->get();
            $active = $pipelines->filter(fn (Pipeline $pipeline): bool => ! $pipeline->isArchived());
            $activeIds = $active->pluck('id')->all();

            if (count($ids) !== count(array_unique($ids)) || array_diff($activeIds, $ids) !== [] || array_diff($ids, $activeIds) !== []) {
                throw ValidationException::withMessages(['order' => __('The order must list every active pipeline once.')]);
            }

            $before = $pipelines->pluck('key')->all();
            $ordered = [
                ...$active->sortBy(fn (Pipeline $pipeline): int|false => array_search($pipeline->id, $ids, true))->values()->all(),
                ...$pipelines->filter(fn (Pipeline $pipeline): bool => $pipeline->isArchived())->values()->all(),
            ];

            foreach ($ordered as $index => $pipeline) {
                if ($pipeline->position !== $index + 1) {
                    Pipeline::query()->whereKey($pipeline->id)->update(['position' => $index + 1]);
                }
            }

            $after = array_map(fn (Pipeline $pipeline): string => $pipeline->key, $ordered);

            if ($before !== $after) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'pipelines.pipeline.reordered',
                    before: ['order' => $before],
                    after: ['order' => $after],
                    actorId: $actor?->id,
                ));
            }
        });
    }
}
