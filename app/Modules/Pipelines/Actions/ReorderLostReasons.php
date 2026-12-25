<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Puts the active lost reasons in the given order (DES-0007, #35); archived
 * ones follow in their current order. Recorded as one audit entry,
 * `pipelines.lost_reason.reordered`, with the keys before and after. The
 * caller authorises `pipelines.pipeline.update`.
 */
class ReorderLostReasons
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    /**
     * @param  list<int>  $ids  Every active reason's id, once
     *
     * @throws ValidationException keyed `order`
     */
    public function handle(?User $actor, array $ids): void
    {
        DB::transaction(function () use ($actor, $ids): void {
            $reasons = LostReason::query()->lockForUpdate()->orderBy('position')->orderBy('id')->get();
            $active = $reasons->filter(fn (LostReason $reason): bool => ! $reason->isArchived());
            $activeIds = $active->pluck('id')->all();

            if (count($ids) !== count(array_unique($ids)) || array_diff($activeIds, $ids) !== [] || array_diff($ids, $activeIds) !== []) {
                throw ValidationException::withMessages(['order' => __('The order must list every active reason once.')]);
            }

            $before = $reasons->pluck('key')->all();
            $ordered = [
                ...$active->sortBy(fn (LostReason $reason): int|false => array_search($reason->id, $ids, true))->values()->all(),
                ...$reasons->filter(fn (LostReason $reason): bool => $reason->isArchived())->values()->all(),
            ];

            foreach ($ordered as $index => $reason) {
                if ($reason->position !== $index + 1) {
                    LostReason::query()->whereKey($reason->id)->update(['position' => $index + 1]);
                }
            }

            $after = array_map(fn (LostReason $reason): string => $reason->key, $ordered);

            if ($before !== $after) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'pipelines.lost_reason.reordered',
                    before: ['order' => $before],
                    after: ['order' => $after],
                    actorId: $actor?->id,
                ));
            }
        });
    }
}
