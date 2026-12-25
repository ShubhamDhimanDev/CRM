<?php

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Enums\PriceChangeStatus;
use App\Modules\Catalogue\Enums\PriceOperation;
use App\Modules\Catalogue\Enums\PriceTarget;
use App\Modules\Catalogue\Events\CatalogueItemsRepriced;
use App\Modules\Catalogue\Models\CataloguePriceChange;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;

/**
 * Closes a bulk price change as completed or failed. One that handled any
 * item is audited as `catalogue.items.repriced`; the items have an entry of
 * their own each. A change that is closed already stays as it is.
 */
class FinishPriceChange
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    public function handle(CataloguePriceChange $change, PriceChangeStatus $status, ?string $reason = null): void
    {
        DB::transaction(function () use ($change, $status, $reason): void {
            $change = CataloguePriceChange::query()->lockForUpdate()->findOrFail($change->id);

            if (! $change->isOpen()) {
                return;
            }

            $change->update([
                'status' => $status,
                'failure_reason' => $reason === null ? null : mb_substr($reason, 0, 255),
                'finished_at' => now(),
            ]);

            if ($change->processed_count > 0) {
                // A fixed cost price is only for those who may see cost prices; the entries of the items have it.
                $isCostPrice = $change->target === PriceTarget::Cost && $change->operation === PriceOperation::Set;

                $this->recordAudit->handle(new AuditEntry(
                    event: 'catalogue.items.repriced',
                    context: [
                        'price_change_id' => $change->id,
                        'status' => $status->value,
                        'target' => $change->target->value,
                        'operation' => $change->operation->value,
                        ...($isCostPrice ? [] : ['value' => $change->value]),
                        'list' => $change->filters,
                        'items' => $change->total_count,
                        'processed' => $change->processed_count,
                        'changed' => $change->item_count,
                    ],
                    actorId: $change->started_by,
                ));
            }

            DB::afterCommit(fn () => CatalogueItemsRepriced::dispatch($change->id));
        });
    }
}
