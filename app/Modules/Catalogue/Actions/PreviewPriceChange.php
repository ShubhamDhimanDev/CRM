<?php

namespace App\Modules\Catalogue\Actions;

use App\Models\User;
use App\Modules\Catalogue\Data\PriceAdjustment;
use App\Modules\Catalogue\Enums\PriceOperation;
use App\Modules\Catalogue\Enums\PriceTarget;
use App\Modules\Catalogue\Models\CataloguePriceChange;
use App\Modules\Catalogue\Queries\PriceChangeItems;
use App\Modules\Platform\Data\Currency;
use Illuminate\Validation\ValidationException;

/**
 * Shows what a bulk price change would do, without changing anything
 * (DES-0009 "Catalogue", #38). The caller authorises
 * `catalogue.item.update`.
 */
class PreviewPriceChange
{
    public const int ROWS = 50;

    public function __construct(
        private readonly PriceChangeRules $rules,
        private readonly PriceChangeItems $items,
    ) {}

    /**
     * `count` items match, of which `keptCount` keep their price because the
     * new one would be below zero. A row without `newPrice` is one of those.
     * `previousChangeId` goes back to `ApplyPriceChange`.
     *
     * @param  array<array-key, mixed>  $filters  As the list's address has them
     * @return array{count: int, keptCount: int, changes: list<array{id: int, name: string, sku: string|null, price: string|null, newPrice: string|null}>, previousChangeId: int|null}
     *
     * @throws ValidationException keyed `filters…`, `target`, `value` or `price_change`
     */
    public function handle(User $user, array $filters, string $search, PriceTarget $target, PriceOperation $operation, string $value): array
    {
        $adjustment = $this->rules->adjustment($user, $target, $operation, $value);
        $latest = CataloguePriceChange::query()->latest('id')->first();
        $this->rules->ensureNoneIsRunning($latest);

        $query = $this->items->query($user, $this->items->selection($user, $filters, $search), $adjustment);
        $currency = Currency::install();
        $changes = [];

        foreach ($query->clone()->orderBy('name')->orderBy('id')->limit(self::ROWS)->get() as $item) {
            $price = $target === PriceTarget::Sell ? $item->sell_price : $item->cost_price;
            $changes[] = [
                'id' => $item->id,
                'name' => $item->name,
                'sku' => $item->sku,
                'price' => $price?->storageValue(),
                'newPrice' => $adjustment->newPrice($price, $currency)?->storageValue(),
            ];
        }

        return [
            'count' => $query->count(),
            'keptCount' => $this->reducesByAmount($adjustment) ? $query->clone()->where($target->column(), '<', ltrim($adjustment->value, '-'))->count() : 0,
            'changes' => $changes,
            'previousChangeId' => $latest?->id,
        ];
    }

    private function reducesByAmount(PriceAdjustment $adjustment): bool
    {
        return $adjustment->operation === PriceOperation::Amount && str_starts_with($adjustment->value, '-');
    }
}
