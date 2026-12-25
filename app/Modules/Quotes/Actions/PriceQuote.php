<?php

namespace App\Modules\Quotes\Actions;

use App\Modules\Catalogue\Actions\PriceDocument;
use App\Modules\Catalogue\Data\KeptDocumentLine;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use App\Modules\Quotes\Data\PricedQuote;
use App\Modules\Quotes\Data\QuoteContent;
use App\Modules\Quotes\Data\QuoteMargin;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Models\QuoteLine;
use Illuminate\Validation\ValidationException;

/**
 * Checks the lines of a quote and works out its totals and margin (DES-0009
 * M7, T2). `SaveQuote` stores the result, the preview only shows it. It
 * writes nothing.
 */
class PriceQuote
{
    public function __construct(private readonly PriceDocument $priceDocument) {}

    /**
     * @param  bool  $isPreview  While someone types: a line may still lack its description
     *
     * @throws ValidationException keyed `lines.<index>.<column>`, `lines` or `discount_value`
     */
    public function handle(Quote $quote, QuoteContent $content, bool $isPreview = false): PricedQuote
    {
        $currency = Currency::of($quote->currency);
        $kept = QuoteLine::query()->where('quote_id', $quote->id)->get()->keyBy('id')
            ->map(fn (QuoteLine $line): KeptDocumentLine => new KeptDocumentLine($line->catalogue_item_id, $line->cost_price, $line->tax_rate_key))
            ->all();

        $priced = $this->priceDocument->handle($content->lines, $kept, $quote->prices_include_tax, $quote->tax_rounding, $currency, $content->discount, $isPreview);
        $costs = [];

        foreach ($priced->lines as ['columns' => $values]) {
            $costs[] = [
                'quantity' => is_numeric($values['quantity']) ? $values['quantity'] : '0',
                'cost' => is_numeric($values['cost_price']) ? Money::of($values['cost_price']) : null,
            ];
        }

        return new PricedQuote($priced->lines, $priced->totals, QuoteMargin::of($priced->totals->netTotal, $costs, $currency), $currency);
    }
}
