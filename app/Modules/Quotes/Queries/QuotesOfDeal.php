<?php

namespace App\Modules\Quotes\Queries;

use App\Models\User;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;

/**
 * The panel with a deal's quotes on the deal page, newest first. It shows
 * the quotes the user may see and whether they may write another one.
 */
class QuotesOfDeal
{
    private const int LISTED = 20;

    public function __construct(private readonly QuoteStates $states) {}

    /**
     * @return array{dealId: int, quotes: list<array{id: int, number: string, title: string|null, status: string, total: string, currency: string, canEdit: bool}>, total: int, canCreate: bool}
     */
    public function handle(Deal $deal, User $user): array
    {
        $query = Quote::query()->visibleTo($user, Quote::VIEW_PERMISSION)->where('quotes.deal_id', $deal->id);

        return [
            'dealId' => $deal->id,
            'total' => (clone $query)->count(),
            'quotes' => array_values($query
                ->orderByDesc('quotes.id')
                ->limit(self::LISTED)
                ->get()
                ->map(fn (Quote $quote): array => [
                    'id' => $quote->id,
                    'number' => $quote->number,
                    'title' => $quote->title,
                    'status' => $this->states->of($quote)->value,
                    'total' => $quote->total->storageValue(),
                    'currency' => $quote->currency,
                    'canEdit' => $quote->status === QuoteStatus::Draft && $user->can('update', $quote),
                ])
                ->all()),
            'canCreate' => $deal->status === DealStatus::Open && $user->can(Quote::CREATE_PERMISSION),
        ];
    }
}
