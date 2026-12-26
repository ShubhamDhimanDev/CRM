<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Events\InvoiceCreated;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalogue\Actions\PriceDocument;
use App\Modules\Catalogue\Actions\SaveDocumentLines;
use App\Modules\Catalogue\Data\DocumentLineContent;
use App\Modules\Catalogue\Data\DocumentTotals;
use App\Modules\Contacts\Actions\EnsureContactNotErased;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Quotes\Data\AcceptedQuote;
use App\Modules\Quotes\Queries\AcceptedQuoteForDeal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Makes an invoice draft for a deal (DES-0011 V3, V4, #43): a copy of the
 * accepted quote with its tax setup and totals, or without one a single line
 * with the deal's title and value. When there is no accepted quote, or the
 * deal is worth something else than the quote, the draft needs a review.
 *
 * The deal is locked first. So its owner cannot change until the invoice is
 * stored, it cannot be deleted meanwhile, and two workers cannot both make
 * the automatic invoice; the unique (`origin`, `origin_ref`) is the backstop.
 * The caller authorises `billing.invoice.create` and seeing the deal.
 */
class CreateInvoiceForDeal
{
    /**
     * `invoices.origin` of an invoice the CRM made by itself.
     */
    public const string AUTOMATIC_ORIGIN = 'billing.trigger';

    public function __construct(
        private readonly AcceptedQuoteForDeal $acceptedQuoteForDeal,
        private readonly PriceDocument $priceDocument,
        private readonly SaveDocumentLines $saveDocumentLines,
        private readonly Settings $settings,
        private readonly InvoiceTimeline $timeline,
        private readonly EnsureContactNotErased $ensureNotErased,
    ) {}

    /**
     * @throws ValidationException keyed `deal` or `currency`
     */
    public function handle(?User $actor, Deal $deal): Invoice
    {
        return DB::transaction(function () use ($actor, $deal): Invoice {
            $deal = Deal::query()->lockForUpdate()->find($deal->id);

            if ($deal === null) {
                throw ValidationException::withMessages(['deal' => __('This deal was deleted.')]);
            }

            $this->ensureNotErased->handle($deal->contact_id, 'deal');

            return $this->create($deal, $actor, []);
        }, attempts: 3);
    }

    /**
     * The one automatic invoice of a deal.
     *
     * @param  list<DealStatus>  $statuses  Where the deal must stand
     * @return Invoice|null Null when the deal already had one, also a discarded one, or stands elsewhere
     */
    public function automatically(int $dealId, array $statuses): ?Invoice
    {
        return DB::transaction(function () use ($dealId, $statuses): ?Invoice {
            $deal = Deal::query()->lockForUpdate()->find($dealId);
            $origin = ['origin' => self::AUTOMATIC_ORIGIN, 'origin_ref' => "deal:{$dealId}"];

            if ($deal === null || ! in_array($deal->status, $statuses, true) || Invoice::query()->where($origin)->exists()) {
                return null;
            }

            if ($deal->contact->isErased()) {
                return null;
            }

            return $this->create($deal, null, $origin);
        }, attempts: 3);
    }

    /**
     * @param  array<string, string>  $origin
     */
    private function create(Deal $deal, ?User $actor, array $origin): Invoice
    {
        $quote = $this->acceptedQuoteForDeal->find($deal->id);
        $document = $quote === null ? $this->fromDeal($deal) : $this->fromQuote($quote);
        $totals = $document['totals'];

        $invoice = Invoice::query()->create([
            ...$origin,
            ...$document['columns'],
            'deal_id' => $deal->id,
            'quote_id' => $quote?->id,
            'contact_id' => $deal->contact_id,
            'owner_id' => $deal->owner_id,
            'team_id' => $deal->team_id,
            'status' => InvoiceStatus::Draft,
            'needs_review' => $quote === null || $deal->value?->equals($quote->dealValue) !== true,
            'subtotal' => $totals->subtotal,
            'discount_total' => $totals->discountTotal,
            'net_total' => $totals->netTotal,
            'tax_total' => $totals->taxTotal,
            'total' => $totals->total,
            'balance_due' => $totals->total,
            'created_by' => $actor?->id,
        ]);

        $this->saveDocumentLines->handle($invoice->lines(), $document['lines'], []);
        $this->timeline->created($invoice, $actor);

        DB::afterCommit(fn () => InvoiceCreated::dispatch($invoice->id, $actor?->id));

        return $invoice;
    }

    /**
     * The quote as the customer accepted it, not calculated again.
     *
     * @return array{columns: array<string, mixed>, lines: list<array{id: null, columns: array<string, mixed>}>, totals: DocumentTotals}
     */
    private function fromQuote(AcceptedQuote $quote): array
    {
        $lines = [];

        foreach ($quote->lines as $index => $line) {
            $lines[] = ['id' => null, 'columns' => [
                'position' => $index,
                'catalogue_item_id' => $line->catalogueItemId,
                'sku' => $line->sku,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit' => $line->unit,
                'unit_price' => $line->unitPrice,
                'cost_price' => $line->costPrice,
                'discount_type' => $line->discount?->type,
                'discount_value' => $line->discount?->value,
                'tax_rate_key' => $line->taxRate->key,
                'tax_name' => $line->taxRate->name,
                'tax_percent' => $line->taxRate->percent,
                'subtotal' => $line->totals->subtotal,
                'discount' => $line->totals->discount,
                'document_discount_share' => $line->totals->documentDiscountShare,
                'net' => $line->totals->net,
                'tax' => $line->totals->tax,
                'total' => $line->totals->total,
            ]];
        }

        return [
            'columns' => [
                'currency' => $quote->currency->code,
                'prices_include_tax' => $quote->pricesIncludeTax,
                'tax_rounding' => $quote->taxRounding,
                'discount_type' => $quote->discount?->type,
                'discount_value' => $quote->discount?->value,
            ],
            'lines' => $lines,
            'totals' => $quote->totals,
        ];
    }

    /**
     * One line at the deal's value, with today's tax setup and default rate.
     *
     * @return array{columns: array<string, mixed>, lines: list<array{id: int|null, columns: array<string, mixed>}>, totals: DocumentTotals}
     *
     * @throws ValidationException keyed `currency`
     */
    private function fromDeal(Deal $deal): array
    {
        $code = $this->settings->get(RegionalSettings::class)->currency;

        if ($code === null) {
            throw ValidationException::withMessages(['currency' => __('Set the currency in the regional settings before writing invoices.')]);
        }

        $tax = $this->settings->get(TaxSettings::class);
        $line = new DocumentLineContent(description: $deal->title, quantity: '1', unitPrice: $deal->value?->storageValue() ?? '0');
        $priced = $this->priceDocument->handle([$line], [], $tax->prices_include_tax, $tax->rounding, Currency::of($code));

        return [
            'columns' => ['currency' => $code, 'prices_include_tax' => $tax->prices_include_tax, 'tax_rounding' => $tax->rounding],
            'lines' => $priced->lines,
            'totals' => $priced->totals,
        ];
    }
}
