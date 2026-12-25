<?php

namespace App\Modules\Catalogue\Queries;

use App\Models\User;
use App\Modules\Catalogue\Enums\PriceTarget;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\CataloguePriceChange;

/**
 * The latest bulk price change with its progress and result, for the
 * catalogue page. Only for those who manage the catalogue; `value` is null
 * for a change of cost prices when the user may not see those.
 */
class LatestPriceChange
{
    /**
     * @return array{id: int, target: array{value: string, label: string}, operation: array{value: string, label: string}, value: string|null, status: array{value: string, label: string}, isOpen: bool, canResume: bool, failureReason: string|null, counts: array{total: int, processed: int, changed: int}, startedBy: string, startedAt: string|null, finishedAt: string|null}|null
     */
    public function handle(User $user): ?array
    {
        if (! $user->can(CatalogueItem::UPDATE_PERMISSION)) {
            return null;
        }

        $change = CataloguePriceChange::query()->with('starter:id,name')->latest('id')->first();

        if ($change === null) {
            return null;
        }

        $showsValue = $change->target === PriceTarget::Sell || $user->can(CatalogueItem::VIEW_COST_PERMISSION);

        return [
            'id' => $change->id,
            'target' => ['value' => $change->target->value, 'label' => __($change->target->label())],
            'operation' => ['value' => $change->operation->value, 'label' => __($change->operation->label())],
            'value' => $showsValue ? $change->value : null,
            'status' => ['value' => $change->status->value, 'label' => __($change->status->label())],
            'isOpen' => $change->isOpen(),
            'canResume' => $change->canResume(),
            'failureReason' => $change->failure_reason,
            'counts' => ['total' => $change->total_count, 'processed' => $change->processed_count, 'changed' => $change->item_count],
            'startedBy' => $change->starter->name,
            'startedAt' => $change->created_at?->toIso8601String(),
            'finishedAt' => $change->finished_at?->toIso8601String(),
        ];
    }
}
