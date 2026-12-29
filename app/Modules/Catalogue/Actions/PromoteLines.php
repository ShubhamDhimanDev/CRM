<?php

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Data\DocumentDiscount;
use App\Modules\Catalogue\Data\DocumentLineContent;
use App\Modules\Catalogue\Data\PromotedLines;
use App\Modules\Catalogue\Enums\DiscountType;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\Promotion;
use App\Modules\Platform\Contracts\Concerns\MoneyRules;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use Illuminate\Database\Eloquent\Collection;

/**
 * Gives each line the promotion that takes most off it, as an amount
 * (DES-0027, #40). A line written by hand gets none, and neither does a line
 * with a discount of its own, also one of 0 percent. It writes nothing, and
 * leaves a line with a mistake for `PriceDocument` to refuse.
 */
class PromoteLines
{
    use MoneyRules;

    /**
     * @param  list<DocumentLineContent>  $lines
     * @param  Collection<int, Promotion>  $promotions  The ones running, the oldest first
     */
    public function handle(array $lines, Collection $promotions, Currency $currency): PromotedLines
    {
        $itemIds = array_values(array_unique(array_filter(array_map(fn (DocumentLineContent $line): ?int => $line->itemId, $lines))));

        if ($promotions->isEmpty() || $itemIds === []) {
            return new PromotedLines($lines, []);
        }

        $items = CatalogueItem::query()->whereKey($itemIds)->get(['id', 'type'])->keyBy('id');
        $promoted = [];
        $applied = [];

        foreach ($lines as $index => $line) {
            $item = $line->itemId === null || $line->discount !== null ? null : $items->get($line->itemId);
            [$promotion, $amount] = $item === null ? [null, Money::zero()] : $this->best($line, $item, $promotions, $currency);

            if ($promotion === null) {
                $promoted[] = $line;

                continue;
            }

            $promoted[] = $line->withDiscount(new DocumentDiscount(DiscountType::Amount, $amount->storageValue()));
            $applied[$index] = $promotion;
        }

        return new PromotedLines($promoted, $applied);
    }

    /**
     * @param  Collection<int, Promotion>  $promotions
     * @return array{Promotion|null, Money}
     */
    private function best(DocumentLineContent $line, CatalogueItem $item, Collection $promotions, Currency $currency): array
    {
        $quantity = $this->plainDecimal(trim($line->quantity), 11);
        $price = $this->plainDecimal(trim($line->unitPrice), 15);
        $best = null;
        $most = Money::zero();

        if ($quantity === null || $price === null) {
            return [null, $most];
        }

        foreach ($promotions as $promotion) {
            $discount = $promotion->isFor($item) ? $promotion->discountOn(Money::of($price), $quantity->value, $currency) : Money::zero();

            if ($discount->compare($most) > 0 && $discount->isStorable()) {
                $best = $promotion;
                $most = $discount;
            }
        }

        return [$best, $most];
    }
}
