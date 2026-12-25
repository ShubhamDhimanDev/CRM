<?php

namespace App\Modules\Quotes\Queries;

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Quotes\Enums\QuoteState;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Tells expired quotes from sent ones (DES-0009 "Quote lifecycle"): a sent
 * quote is expired once its last valid day is over in the install's
 * timezone.
 */
class QuoteStates
{
    public function __construct(private readonly Settings $settings) {}

    public function of(Quote $quote): QuoteState
    {
        if ($quote->status === QuoteStatus::Sent && $quote->valid_until !== null && substr($quote->valid_until, 0, 10) < $this->today()) {
            return QuoteState::Expired;
        }

        return QuoteState::from($quote->status->value);
    }

    /**
     * Limits a query of quotes to those in any of the states.
     *
     * @param  Builder<Model>  $query
     * @param  non-empty-list<QuoteState>  $states
     * @return Builder<Model>
     */
    public function constrain(Builder $query, array $states): Builder
    {
        $today = $this->today();

        return $query->where(function (Builder $quotes) use ($states, $today): void {
            foreach ($states as $state) {
                $quotes->orWhere(function (Builder $query) use ($state, $today): void {
                    $lastDay = $query->qualifyColumn('valid_until');
                    $query->where($query->qualifyColumn('status'), $state->status());

                    match ($state) {
                        QuoteState::Expired => $query->where($lastDay, '<', $today),
                        QuoteState::Sent => $query->where(fn (Builder $valid): Builder => $valid->whereNull($lastDay)->orWhere($lastDay, '>=', $today)),
                        default => null,
                    };
                });
            }
        });
    }

    /**
     * Today as the business counts days, `Y-m-d`.
     */
    public function today(): string
    {
        return CarbonImmutable::now($this->settings->get(RegionalSettings::class)->timezone)->toDateString();
    }
}
