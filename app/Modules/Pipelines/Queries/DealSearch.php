<?php

namespace App\Modules\Pipelines\Queries;

use App\Models\User;
use App\Modules\Contacts\Queries\ContactSearch;
use App\Modules\Pipelines\Data\Settings\PipelineLabelsSettings;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\PipelinesModule;
use App\Modules\Platform\Contracts\SearchProvider;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\SearchResult;
use App\Modules\Platform\Queries\CustomFieldQuery;
use App\Modules\Platform\Queries\FullTextSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Finds deals (DES-0007 "Quick search") by title, by what finds their
 * contact, by their number (`123` or `#123`), and by the start of a
 * searchable custom text field, such as a vehicle registration.
 */
class DealSearch implements SearchProvider
{
    public function __construct(
        private readonly FullTextSearch $text,
        private readonly ContactSearch $contacts,
        private readonly CustomFieldQuery $customFields,
        private readonly Settings $settings,
    ) {}

    public function key(): string
    {
        return Deal::ALIAS;
    }

    public function label(): string
    {
        return $this->settings->get(PipelineLabelsSettings::class)->plural;
    }

    public function module(): string
    {
        return PipelinesModule::key();
    }

    public function permission(): string
    {
        return Deal::VIEW_PERMISSION;
    }

    public function constrain(Builder $query, string $term): void
    {
        $this->text->whereFoundBy($query, $this->probes($term));
    }

    /**
     * The deal with the number first, then open deals, then the newest.
     */
    public function results(User $user, string $term, int $limit): array
    {
        $query = Deal::query()->visibleTo($user, Deal::VIEW_PERMISSION);
        $this->constrain($query, $term);
        $deals = $query
            ->with(['contact:id,display_name', 'stage:id,name'])
            ->orderByRaw('case when deals.id = ? then 0 else 1 end', [$this->number($term) ?? 0])
            ->orderByRaw("case when deals.status = 'open' then 0 else 1 end")
            ->orderByDesc('deals.id')
            ->limit($limit)
            ->get(['id', 'title', 'contact_id', 'stage_id']);
        $results = [];

        foreach ($deals as $deal) {
            $results[] = new SearchResult($deal->id, $deal->title, $deal->contact->display_name.' · '.$deal->stage->name, route('deals.show', $deal, absolute: false));
        }

        return $results;
    }

    /**
     * @return non-empty-list<QueryBuilder>
     */
    private function probes(string $term): array
    {
        $term = FullTextSearch::clean($term);
        $probes = [
            $this->text->words($this->ids(), 'deals.title', $term),
            $this->ids()->whereIn('deals.contact_id', $this->text->foundIds($this->contacts->probes($term))),
        ];
        $number = $this->number($term);

        if ($number !== null) {
            $probes[] = $this->ids()->where('deals.id', $number);
        }

        $fields = $this->customFields->searchableIds(Deal::ALIAS, $term);

        return $fields === null ? $probes : [...$probes, $fields];
    }

    private function number(string $term): ?int
    {
        return preg_match('/^#?(\d{1,18})$/', FullTextSearch::clean($term), $match) === 1 ? (int) $match[1] : null;
    }

    private function ids(): QueryBuilder
    {
        return Deal::query()->toBase()->select('deals.id as id');
    }
}
