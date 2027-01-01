<?php

namespace App\Modules\Quotes\Queries;

use App\Models\User;
use App\Modules\Catalogue\Data\DocumentTaxTotal;
use App\Modules\Catalogue\Data\PrintableLine;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Queries\ItemDetails;
use App\Modules\Communications\Queries\LastMessageAbout;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Platform\Data\Currency;
use App\Modules\Quotes\Actions\EmailQuote;
use App\Modules\Quotes\Data\PricedQuote;
use App\Modules\Quotes\Data\QuoteMargin;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Models\QuoteLine;

/**
 * A quote as the browser gets it, for the quote page and the builder. The
 * keys `costPrice` and `margin` exist only for a user who may see cost
 * prices. The caller authorises viewing.
 */
class QuoteDetails
{
    public function __construct(
        private readonly QuoteStates $states,
        private readonly LastMessageAbout $lastMessageAbout,
        private readonly QuotePdf $quotePdf,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Quote $quote, User $user): array
    {
        $showsStock = in_array($quote->status, [QuoteStatus::Draft, QuoteStatus::Sent], true) && $user->can(CatalogueItem::VIEW_PERMISSION);
        $quote->loadMissing(['deal:id,title,status,owner_id,team_id,deleted_at', 'contact', 'owner:id,name', 'team:id,name', 'creator:id,name', $showsStock ? 'lines.item' : 'lines', 'revisedFrom']);
        $seesCost = $this->seesCost($user);

        return [
            'id' => $quote->id,
            'number' => $quote->number,
            'title' => $quote->title,
            'status' => $this->states->of($quote)->value,
            'deal' => [
                'id' => $quote->deal->id,
                'title' => $quote->deal->title,
                'isOpen' => self::isDealOpen($quote),
                'canView' => ! $quote->deal->trashed() && $user->can('view', $quote->deal),
            ],
            'contact' => [
                'id' => $quote->contact->id,
                'displayName' => $quote->contact->display_name,
                'email' => $quote->contact->email,
                'canView' => ! $quote->contact->trashed() && $user->can('view', $quote->contact),
            ],
            'owner' => $quote->owner === null ? null : ['id' => $quote->owner->id, 'name' => $quote->owner->name],
            'team' => $quote->team === null ? null : ['id' => $quote->team->id, 'name' => $quote->team->name],
            'currency' => $quote->currency,
            'pricesIncludeTax' => $quote->prices_include_tax,
            'intro' => $quote->intro,
            'terms' => $quote->terms,
            ...$this->discount($quote),
            'appliesPromotions' => $quote->applies_promotions,
            'issueDate' => $quote->issue_date,
            'validUntil' => $quote->valid_until,
            'createdAt' => $quote->created_at?->toIso8601String(),
            'createdBy' => $quote->creator?->name,
            'sentAt' => $quote->sent_at?->toIso8601String(),
            'email' => $quote->status === QuoteStatus::Draft ? null : $this->email($quote),
            'acceptedAt' => $quote->accepted_at?->toIso8601String(),
            'acceptedName' => $quote->accepted_name,
            'supersededAt' => $quote->superseded_at?->toIso8601String(),
            'cancelledAt' => $quote->cancelled_at?->toIso8601String(),
            'revisedFrom' => $quote->revisedFrom === null ? null : $this->reference($quote->revisedFrom),
            'hasPdf' => $quote->status === QuoteStatus::Draft || $this->quotePdf->storedPath($quote) !== null,
            'lines' => array_values($quote->lines->map(fn (QuoteLine $line): array => [...$this->line($line, $seesCost), 'stock' => $showsStock ? ItemDetails::stock($line->item) : null])->all()),
            'totals' => $this->storedTotals($quote, $seesCost),
        ];
    }

    /**
     * Whether the quote can still be sent or get a new version.
     */
    public static function isDealOpen(Quote $quote): bool
    {
        return ! $quote->deal->trashed() && $quote->deal->status === DealStatus::Open;
    }

    /**
     * The totals of content that is not stored, for the builder while someone
     * types.
     *
     * @return array<string, mixed>
     */
    public function preview(PricedQuote $priced, User $user): array
    {
        $preview = $priced->totals->toArray();
        $preview['totals']['promotion'] = $priced->promotion?->name;

        foreach ($priced->lines as $index => ['columns' => $values]) {
            $preview['lines'][$index]['promotion'] = $values['promotion_name'] ?? null;
        }

        if ($this->seesCost($user)) {
            $preview['totals']['margin'] = $priced->margin->toArray();
        }

        return $preview;
    }

    /**
     * What became of the last email with the quote.
     *
     * @return array{status: string, address: string|null, error: string|null, deliveredAt: string|null, createdAt: string|null}|null
     */
    private function email(Quote $quote): ?array
    {
        $message = $this->lastMessageAbout->find($quote, EmailQuote::TEMPLATE);

        return $message === null ? null : [
            'status' => $message->status->value,
            'address' => $message->to_address,
            'error' => $message->error,
            'deliveredAt' => $message->delivered_at?->toIso8601String(),
            'createdAt' => $message->created_at?->toIso8601String(),
        ];
    }

    private function seesCost(User $user): bool
    {
        return $user->can(CatalogueItem::VIEW_COST_PERMISSION);
    }

    /**
     * @return array{id: int, number: string, status: string}
     */
    private function reference(Quote $quote): array
    {
        return ['id' => $quote->id, 'number' => $quote->number, 'status' => $this->states->of($quote)->value];
    }

    /**
     * The discount a person entered. That of a promotion is worked out anew
     * on every save, so the form must not send it back as one of theirs.
     *
     * @return array{discountType: string|null, discountValue: string|null}
     */
    private function discount(Quote|QuoteLine $record): array
    {
        return $record->promotion_id !== null
            ? ['discountType' => null, 'discountValue' => null]
            : ['discountType' => $record->discount_type?->value, 'discountValue' => $record->discount_value];
    }

    /**
     * @return array<string, mixed>
     */
    private function line(QuoteLine $line, bool $seesCost): array
    {
        return [
            'id' => $line->id,
            'catalogueItemId' => $line->catalogue_item_id,
            'sku' => $line->sku,
            'description' => $line->description,
            'quantity' => $line->quantity,
            'unit' => $line->unit,
            'unitPrice' => $line->unit_price->storageValue(),
            ...($seesCost ? ['costPrice' => $line->cost_price?->storageValue()] : []),
            ...$this->discount($line),
            'promotion' => $line->promotion_name,
            'taxRateKey' => $line->tax_rate_key,
            'taxName' => $line->tax_name,
            'taxPercent' => $line->tax_percent,
            'subtotal' => $line->subtotal->storageValue(),
            'discount' => $line->discount->storageValue(),
            'net' => $line->net->storageValue(),
            'tax' => $line->tax->storageValue(),
            'total' => $line->total->storageValue(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function storedTotals(Quote $quote, bool $seesCost): array
    {
        $costs = [];

        foreach ($quote->lines as $line) {
            $costs[] = ['quantity' => $line->quantity, 'cost' => $line->cost_price];
        }

        return [
            'subtotal' => $quote->subtotal->storageValue(),
            'discountTotal' => $quote->discount_total->storageValue(),
            'netTotal' => $quote->net_total->storageValue(),
            'promotion' => $quote->promotion_name,
            'taxTotal' => $quote->tax_total->storageValue(),
            'total' => $quote->total->storageValue(),
            'taxes' => array_map(fn (DocumentTaxTotal $tax): array => $tax->toArray(), DocumentTaxTotal::ofLines($quote->lines->map(fn (QuoteLine $line): PrintableLine => $line->printable()))),
            ...($seesCost ? ['margin' => QuoteMargin::of($quote->net_total, $costs, Currency::of($quote->currency))->toArray()] : []),
        ];
    }
}
