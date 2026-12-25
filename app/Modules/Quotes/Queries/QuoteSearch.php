<?php

namespace App\Modules\Quotes\Queries;

use App\Models\User;
use App\Modules\Contacts\Queries\ContactSearch;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\SearchProvider;
use App\Modules\Platform\Data\SearchResult;
use App\Modules\Platform\Queries\FullTextSearch;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\QuotesModule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Finds quotes by the start of the number, the words of the deal's title and
 * the contact.
 */
class QuoteSearch implements SearchProvider
{
    public function __construct(
        private readonly FullTextSearch $text,
        private readonly ContactSearch $contacts,
    ) {}

    public function key(): string
    {
        return Quote::ALIAS;
    }

    public function label(): string
    {
        return __('Quotes');
    }

    public function module(): string
    {
        return QuotesModule::key();
    }

    public function permission(): string
    {
        return Quote::VIEW_PERMISSION;
    }

    public function constrain(Builder $query, string $term): void
    {
        $this->text->whereFoundBy($query, $this->probes($term));
    }

    public function results(User $user, string $term, int $limit): array
    {
        $query = Quote::query()->visibleTo($user, Quote::VIEW_PERMISSION);
        $this->constrain($query, $term);

        return array_values($query
            ->with(['contact:id,display_name'])
            ->orderByDesc('quotes.id')
            ->limit($limit)
            ->get(['id', 'number', 'contact_id'])
            ->map(fn (Quote $quote): SearchResult => new SearchResult($quote->id, $quote->number, $quote->contact->display_name, route('quotes.show', $quote, absolute: false)))
            ->all());
    }

    /**
     * @return non-empty-list<QueryBuilder>
     */
    private function probes(string $term): array
    {
        $term = FullTextSearch::clean($term);
        $deals = $this->text->words(Deal::query()->toBase()->select('deals.id as id'), 'deals.title', $term);
        $probes = [
            $this->ids()->whereIn('quotes.deal_id', $this->text->foundIds([$deals])),
            $this->ids()->whereIn('quotes.contact_id', $this->text->foundIds($this->contacts->probes($term))),
        ];

        return $term === '' ? $probes : [...$probes, $this->text->prefix($this->ids(), 'quotes.number', $term)];
    }

    private function ids(): QueryBuilder
    {
        return Quote::query()->toBase()->select('quotes.id as id');
    }
}
