<?php

namespace App\Modules\Catalogue\Queries;

use App\Models\User;
use App\Modules\Catalogue\CatalogueModule;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Platform\Contracts\SearchProvider;
use App\Modules\Platform\Data\SearchResult;
use App\Modules\Platform\Queries\CustomFieldQuery;
use App\Modules\Platform\Queries\FullTextSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Finds catalogue items by the words of the name, the start of the SKU, and
 * the start of a searchable custom text field such as a size (DES-0009
 * "Search (quote builder)"). The list searches all items, lines are offered
 * active ones only.
 */
class ItemSearch implements SearchProvider
{
    public const int MAX_RESULTS = 20;

    public function __construct(
        private readonly FullTextSearch $text,
        private readonly CustomFieldQuery $customFields,
    ) {}

    public function key(): string
    {
        return CatalogueItem::ALIAS;
    }

    public function label(): string
    {
        return __('Catalogue');
    }

    public function module(): string
    {
        return CatalogueModule::key();
    }

    public function permission(): string
    {
        return CatalogueItem::VIEW_PERMISSION;
    }

    public function constrain(Builder $query, string $term): void
    {
        $this->text->whereFoundBy($query, $this->probes($term));
    }

    public function results(User $user, string $term, int $limit): array
    {
        if (! $user->can(CatalogueItem::VIEW_PERMISSION)) {
            return [];
        }

        return array_values($this->offered($term, $limit)
            ->map(fn (CatalogueItem $item): SearchResult => new SearchResult($item->id, $item->name, $item->sku, route('catalogue.items.show', $item, absolute: false)))
            ->all());
    }

    /**
     * Items a quote or invoice line can use, the one with exactly this SKU
     * first. The caller authorises `catalogue.item.view`.
     *
     * @return Collection<int, CatalogueItem>
     */
    public function offered(string $term, int $limit = self::MAX_RESULTS): Collection
    {
        $query = CatalogueItem::query()->offered();
        $this->constrain($query, $term);

        return $query
            ->orderByRaw('case when catalogue_items.sku_normalized = ? then 0 else 1 end', [(string) CatalogueItem::normalizeSku($term)])
            ->orderBy('catalogue_items.name')
            ->orderBy('catalogue_items.id')
            ->limit(min($limit, self::MAX_RESULTS))
            ->get();
    }

    /**
     * @return non-empty-list<QueryBuilder>
     */
    private function probes(string $term): array
    {
        $term = FullTextSearch::clean($term);
        $probes = [$this->text->words($this->ids(), 'catalogue_items.name', $term)];
        $sku = CatalogueItem::normalizeSku($term);

        if ($sku !== null) {
            $probes[] = $this->text->prefix($this->ids(), 'catalogue_items.sku_normalized', $sku);
        }

        $fields = $this->customFields->searchableIds(CatalogueItem::ALIAS, $term);

        return $fields === null ? $probes : [...$probes, $fields];
    }

    private function ids(): QueryBuilder
    {
        return CatalogueItem::query()->toBase()->select('catalogue_items.id as id');
    }
}
