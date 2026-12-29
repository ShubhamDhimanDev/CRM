<?php

namespace App\Modules\Quotes\Actions;

use App\Models\User;
use App\Modules\Catalogue\Actions\SaveDocumentLines;
use App\Modules\Quotes\Data\QuoteContent;
use App\Modules\Quotes\Data\Settings\QuoteDefaultsSettings;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Stores what the quote builder holds (DES-0009 "Quotes", T7): texts,
 * discount and lines of a draft, with the totals of the calculator and the
 * promotions of today (DES-0027). Lines left out are removed. The caller authorises `update` on the quote.
 */
class SaveQuote
{
    public const int TITLE_MAX = 255;

    public function __construct(
        private readonly PriceQuote $priceQuote,
        private readonly SaveDocumentLines $saveDocumentLines,
    ) {}

    /**
     * @throws ValidationException keyed `quote`, `title`, `intro`, `terms`, `discount_value`, `lines` or `lines.<index>.<column>`
     */
    public function handle(?User $actor, Quote $quote, QuoteContent $content): Quote
    {
        $optional = fn (?string $text): ?string => trim((string) $text) === '' ? null : trim((string) $text);
        $texts = ['title' => $optional($content->title), 'intro' => $optional($content->intro), 'terms' => $optional($content->terms)];

        Validator::make($texts, [
            'title' => ['nullable', 'string', 'max:'.self::TITLE_MAX],
            'intro' => ['nullable', 'string', 'max:'.QuoteDefaultsSettings::TEXT_MAX],
            'terms' => ['nullable', 'string', 'max:'.QuoteDefaultsSettings::TEXT_MAX],
        ])->validate();

        return DB::transaction(function () use ($quote, $content, $texts): Quote {
            $quote = Quote::query()->lockForUpdate()->findOrFail($quote->id);

            if ($quote->status !== QuoteStatus::Draft) {
                throw ValidationException::withMessages(['quote' => __('Only a draft can be changed. Make a new version of this quote instead.')]);
            }

            $priced = $this->priceQuote->handle($quote, $content);
            $linesChanged = $this->saveDocumentLines->handle($quote->lines(), $priced->lines, ['quote' => __('Someone else changed this quote meanwhile. Reload the page before you go on.')]);

            $quote->fill([
                ...$texts,
                'discount_type' => $priced->discount?->type,
                'discount_value' => $priced->discount?->value,
                'applies_promotions' => $content->appliesPromotions ?? $quote->applies_promotions,
                'promotion_id' => $priced->promotion?->id,
                'promotion_name' => $priced->promotion?->name,
                'subtotal' => $priced->totals->subtotal,
                'discount_total' => $priced->totals->discountTotal,
                'net_total' => $priced->totals->netTotal,
                'tax_total' => $priced->totals->taxTotal,
                'total' => $priced->totals->total,
            ]);

            if ($quote->isDirty()) {
                $quote->save();
            } elseif ($linesChanged) {
                $quote->touch();
            }

            return $quote;
        });
    }
}
