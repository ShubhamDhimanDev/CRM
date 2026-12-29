<?php

namespace App\Modules\Catalogue\Queries;

use App\Modules\Catalogue\Enums\PromotionKind;
use App\Modules\Catalogue\Enums\PromotionScope;
use App\Modules\Catalogue\Enums\PromotionStatus;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\Promotion;

/**
 * The promotions as the browser gets them, for their page. The caller
 * authorises viewing.
 */
class PromotionDetails
{
    public function __construct(private readonly RunningPromotions $running) {}

    /**
     * The running ones first, then the scheduled, the ended and those
     * switched off; the newest first in each.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $today = $this->running->today();
        $order = array_flip(array_column(PromotionStatus::cases(), 'value'));

        return array_values(Promotion::query()
            ->with('items:catalogue_items.id,name,sku')
            ->orderByDesc('id')
            ->get()
            ->sortBy(fn (Promotion $promotion): int => $order[$promotion->status($today)->value])
            ->map(fn (Promotion $promotion): array => $this->one($promotion, $today))
            ->all());
    }

    /**
     * What the form offers.
     *
     * @return array{kinds: list<array{value: string, label: string}>, scopes: list<array{value: string, label: string}>, today: string}
     */
    public function choices(): array
    {
        return [
            'kinds' => array_map(fn (PromotionKind $kind): array => ['value' => $kind->value, 'label' => __($kind->label())], PromotionKind::cases()),
            'scopes' => array_map(fn (PromotionScope $scope): array => ['value' => $scope->value, 'label' => __($scope->label())], PromotionScope::cases()),
            'today' => $this->running->today(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function one(Promotion $promotion, string $today): array
    {
        $status = $promotion->status($today);

        return [
            'id' => $promotion->id,
            'name' => $promotion->name,
            'kind' => $promotion->kind->value,
            'buyQuantity' => $promotion->buy_quantity,
            'payQuantity' => $promotion->pay_quantity,
            'amountOff' => $promotion->amount_off?->storageValue(),
            'percent' => $promotion->percent,
            'scope' => $promotion->scope->value,
            'items' => array_values($promotion->items->map(fn (CatalogueItem $item): array => ['id' => $item->id, 'name' => $item->name, 'sku' => $item->sku])->all()),
            'startsOn' => substr($promotion->starts_on, 0, 10),
            'endsOn' => $promotion->ends_on === null ? null : substr($promotion->ends_on, 0, 10),
            'isActive' => $promotion->is_active,
            'status' => ['value' => $status->value, 'label' => __($status->label())],
        ];
    }
}
