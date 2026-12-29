<?php

namespace App\Modules\Quotes\Actions;

use App\Modules\Catalogue\Actions\PriceDocument;
use App\Modules\Catalogue\Actions\PromoteLines;
use App\Modules\Catalogue\Data\DocumentDiscount;
use App\Modules\Catalogue\Data\KeptDocumentLine;
use App\Modules\Catalogue\Data\PromotedLines;
use App\Modules\Catalogue\Enums\DiscountType;
use App\Modules\Catalogue\Enums\PromotionKind;
use App\Modules\Catalogue\Models\Promotion;
use App\Modules\Catalogue\Queries\RunningPromotions;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use App\Modules\Quotes\Data\PricedQuote;
use App\Modules\Quotes\Data\QuoteContent;
use App\Modules\Quotes\Data\QuoteMargin;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Models\QuoteLine;
use App\Modules\Quotes\Queries\FirstOrder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Checks the lines of a quote and works out its totals and margin (DES-0009
 * M7, T2), with the promotions of today (DES-0027). `SaveQuote` stores the
 * result, the preview only shows it. It writes nothing.
 *
 * Promotions are not added up: the customer gets those on the lines or the
 * one for a first order, whichever makes the quote cheaper. A discount
 * entered by hand always stays and takes the place of a promotion.
 */
class PriceQuote
{
    public function __construct(
        private readonly PriceDocument $priceDocument,
        private readonly PromoteLines $promoteLines,
        private readonly RunningPromotions $runningPromotions,
        private readonly FirstOrder $firstOrder,
    ) {}

    /**
     * @param  bool  $isPreview  While someone types: a line may still lack its description
     *
     * @throws ValidationException keyed `lines.<index>.<column>`, `lines` or `discount_value`
     */
    public function handle(Quote $quote, QuoteContent $content, bool $isPreview = false): PricedQuote
    {
        $currency = Currency::of($quote->currency);
        $promotions = ($content->appliesPromotions ?? $quote->applies_promotions) ? $this->runningPromotions->get() : new Collection;
        $promoted = $this->promoteLines->handle($content->lines, $promotions, $currency);
        $withLinePromotions = $this->price($quote, $currency, $isPreview, $promoted, $content->discount);
        $firstOrder = $content->discount === null ? $this->firstOrderPromotion($quote, $promotions) : null;

        if ($firstOrder === null) {
            return $withLinePromotions;
        }

        $withFirstOrder = $this->price($quote, $currency, $isPreview, new PromotedLines($content->lines, []), new DocumentDiscount(DiscountType::Percent, (string) $firstOrder->percent), $firstOrder);

        return $withFirstOrder->totals->total->compare($withLinePromotions->totals->total) < 0 ? $withFirstOrder : $withLinePromotions;
    }

    /**
     * @param  Promotion|null  $promotion  The one behind the discount on the whole quote
     *
     * @throws ValidationException
     */
    private function price(Quote $quote, Currency $currency, bool $isPreview, PromotedLines $promoted, ?DocumentDiscount $discount, ?Promotion $promotion = null): PricedQuote
    {
        $kept = QuoteLine::query()->where('quote_id', $quote->id)->get()->keyBy('id')
            ->map(fn (QuoteLine $line): KeptDocumentLine => new KeptDocumentLine($line->catalogue_item_id, $line->cost_price, $line->tax_rate_key))
            ->all();

        $priced = $this->priceDocument->handle($promoted->lines, $kept, $quote->prices_include_tax, $quote->tax_rounding, $currency, $discount, $isPreview);
        $costs = [];
        $lines = [];

        foreach ($priced->lines as $index => ['id' => $id, 'columns' => $values]) {
            $costs[] = [
                'quantity' => is_numeric($values['quantity']) ? $values['quantity'] : '0',
                'cost' => is_numeric($values['cost_price']) ? Money::of($values['cost_price']) : null,
            ];
            $linePromotion = $promoted->promotions[$index] ?? null;
            $lines[] = ['id' => $id, 'columns' => [...$values, 'promotion_id' => $linePromotion?->id, 'promotion_name' => $linePromotion?->name]];
        }

        return new PricedQuote($lines, $priced->totals, QuoteMargin::of($priced->totals->netTotal, $costs, $currency), $currency, $discount, $promotion);
    }

    /**
     * The one with the highest percentage, for a customer's first order.
     *
     * @param  Collection<int, Promotion>  $promotions
     */
    private function firstOrderPromotion(Quote $quote, Collection $promotions): ?Promotion
    {
        $best = $promotions
            ->filter(fn (Promotion $promotion): bool => $promotion->kind === PromotionKind::FirstOrder)
            ->sortByDesc(fn (Promotion $promotion): float => (float) $promotion->percent)
            ->first();

        return $best !== null && $this->firstOrder->isFirst($quote) ? $best : null;
    }
}
