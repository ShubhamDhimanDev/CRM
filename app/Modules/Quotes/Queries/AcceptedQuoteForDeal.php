<?php

namespace App\Modules\Quotes\Queries;

use App\Modules\Catalogue\Data\DocumentDiscount;
use App\Modules\Catalogue\Data\DocumentLineTotals;
use App\Modules\Catalogue\Data\DocumentTaxRate;
use App\Modules\Catalogue\Data\DocumentTaxTotal;
use App\Modules\Catalogue\Data\DocumentTotals;
use App\Modules\Catalogue\Data\PrintableLine;
use App\Modules\Catalogue\Enums\DiscountType;
use App\Modules\Platform\Data\Currency;
use App\Modules\Quotes\Data\AcceptedQuote;
use App\Modules\Quotes\Data\AcceptedQuoteLine;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Models\QuoteLine;

/**
 * The quote the customer accepted for a deal, which Billing invoices
 * (DES-0009 "What TASK-0009 consumes"). A deal can get a new quote after
 * one was accepted; then the one accepted last counts.
 */
class AcceptedQuoteForDeal
{
    public function find(int $dealId): ?AcceptedQuote
    {
        $quote = Quote::query()
            ->with('lines')
            ->where('deal_id', $dealId)
            ->where('status', QuoteStatus::Accepted)
            ->orderByDesc('accepted_at')
            ->orderByDesc('id')
            ->first();

        if ($quote === null) {
            return null;
        }

        $lines = array_values($quote->lines->map($this->line(...))->all());

        return new AcceptedQuote(
            id: $quote->id,
            number: $quote->number,
            title: $quote->title,
            currency: Currency::of($quote->currency),
            pricesIncludeTax: $quote->prices_include_tax,
            taxRounding: $quote->tax_rounding,
            discount: $this->discount($quote->discount_type, $quote->discount_value),
            lines: $lines,
            totals: new DocumentTotals(
                lines: array_map(fn (AcceptedQuoteLine $line): DocumentLineTotals => $line->totals, $lines),
                taxes: DocumentTaxTotal::ofLines($quote->lines->map(fn (QuoteLine $line): PrintableLine => $line->printable())),
                subtotal: $quote->subtotal,
                discountTotal: $quote->discount_total,
                netTotal: $quote->net_total,
                taxTotal: $quote->tax_total,
                total: $quote->total,
            ),
            dealValue: $quote->dealValue(),
        );
    }

    private function line(QuoteLine $line): AcceptedQuoteLine
    {
        return new AcceptedQuoteLine(
            catalogueItemId: $line->catalogue_item_id,
            sku: $line->sku,
            description: $line->description,
            quantity: $line->quantity,
            unit: $line->unit,
            unitPrice: $line->unit_price,
            costPrice: $line->cost_price,
            discount: $this->discount($line->discount_type, $line->discount_value),
            taxRate: new DocumentTaxRate($line->tax_rate_key, $line->tax_name, $line->tax_percent),
            totals: new DocumentLineTotals($line->subtotal, $line->discount, $line->document_discount_share, $line->net, $line->tax, $line->total),
        );
    }

    private function discount(?DiscountType $type, ?string $value): ?DocumentDiscount
    {
        return $type === null || $value === null ? null : new DocumentDiscount($type, $value);
    }
}
