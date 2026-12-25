<?php

namespace App\Modules\Quotes\Actions;

use App\Models\User;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Actions\NextNumber;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Quotes\Data\Settings\QuoteDefaultsSettings;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Starts a draft on an open deal (DES-0009 "Quotes", T2, T6): numbered, with
 * the deal's contact, owner and team, and the currency, tax setup and
 * default texts of this moment. The caller authorises `quotes.quote.create`
 * and seeing the deal.
 */
class CreateQuote
{
    public function __construct(
        private readonly NextNumber $nextNumber,
        private readonly Settings $settings,
    ) {}

    /**
     * @throws ValidationException keyed `deal` or `currency`
     */
    public function handle(?User $actor, Deal $deal): Quote
    {
        $currency = $this->settings->get(RegionalSettings::class)->currency;

        if ($currency === null) {
            throw ValidationException::withMessages(['currency' => __('Set the currency in the regional settings before writing quotes.')]);
        }

        $tax = $this->settings->get(TaxSettings::class);
        $defaults = $this->settings->get(QuoteDefaultsSettings::class);

        return DB::transaction(function () use ($actor, $deal, $currency, $tax, $defaults): Quote {
            $deal = self::lockOpenDeal($deal->id);

            return Quote::query()->create([
                'deal_id' => $deal->id,
                'contact_id' => $deal->contact_id,
                'owner_id' => $deal->owner_id,
                'team_id' => $deal->team_id,
                'status' => QuoteStatus::Draft,
                'currency' => $currency,
                'prices_include_tax' => $tax->prices_include_tax,
                'tax_rounding' => $tax->rounding,
                'intro' => $defaults->intro,
                'terms' => $defaults->terms,
                'created_by' => $actor?->id,
                'number' => $this->nextNumber->handle(Quote::NUMBER_SEQUENCE),
            ]);
        }, attempts: 3);
    }

    /**
     * The deal, locked so that its owner cannot change until the quote is
     * stored. Locks are taken in the order deal, quote, number.
     *
     * @throws ValidationException keyed `deal`
     */
    public static function lockOpenDeal(int $dealId): Deal
    {
        $deal = Deal::query()->lockForUpdate()->find($dealId);

        if ($deal === null || $deal->status !== DealStatus::Open) {
            throw ValidationException::withMessages(['deal' => __('Quotes can only be written and sent while the deal is open.')]);
        }

        return $deal;
    }
}
