<?php

namespace App\Modules\Quotes\Actions;

use App\Models\User;
use App\Modules\Platform\Actions\NextNumber;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Makes a new version of a sent quote (DES-0009 T7): a draft with its own
 * number and a copy of the texts, lines, tax setup and totals. The sent quote
 * stays valid until the new version is sent. The caller authorises `update`
 * on the quote.
 */
class ReviseQuote
{
    public function __construct(private readonly NextNumber $nextNumber) {}

    /**
     * @return Quote The new draft
     *
     * @throws ValidationException keyed `quote` or `deal`
     */
    public function handle(?User $actor, Quote $quote): Quote
    {
        return DB::transaction(function () use ($actor, $quote): Quote {
            $deal = CreateQuote::lockOpenDeal($quote->deal_id);
            $quote = Quote::query()->lockForUpdate()->findOrFail($quote->id);

            if ($quote->status !== QuoteStatus::Sent) {
                throw ValidationException::withMessages(['quote' => __('Only a sent quote can get a new version.')]);
            }

            $draft = Quote::query()->where('revised_from_id', $quote->id)->where('status', QuoteStatus::Draft)->first(['id', 'number']);

            if ($draft !== null) {
                throw ValidationException::withMessages(['quote' => __('There is already a new version of this quote: draft :number.', ['number' => $draft->number])]);
            }

            $revision = Quote::query()->create([
                ...$quote->only(['title', 'currency', 'prices_include_tax', 'tax_rounding', 'discount_type', 'discount_value', 'applies_promotions', 'promotion_id', 'promotion_name', 'subtotal', 'discount_total', 'net_total', 'tax_total', 'total', 'intro', 'terms']),
                'deal_id' => $deal->id,
                'contact_id' => $deal->contact_id,
                'owner_id' => $deal->owner_id,
                'team_id' => $deal->team_id,
                'status' => QuoteStatus::Draft,
                'revised_from_id' => $quote->id,
                'created_by' => $actor?->id,
                'number' => $this->nextNumber->handle(Quote::NUMBER_SEQUENCE),
            ]);

            foreach ($quote->lines()->get() as $line) {
                $line->replicate()->fill(['quote_id' => $revision->id])->save();
            }

            return $revision;
        }, attempts: 3);
    }
}
