<?php

namespace App\Modules\Platform\Data\Lists;

/**
 * What a list shows (DES-0005 "URL and request format"): filters combined
 * with AND, the sort and the column keys in display order. Sent to the page
 * as `listState` and stored in saved views.
 */
final readonly class ListState
{
    /**
     * @param  list<ActiveFilter>  $filters
     * @param  list<string>  $columns
     * @param  string  $search  What the search box holds; saved views leave it out
     */
    public function __construct(
        public array $filters,
        public ?ListSort $sort,
        public array $columns,
        public string $search = '',
    ) {}

    /**
     * @return array{filters: list<array{filter: string, operator: string, value?: string|list<string>}>, sort: array{column: string, direction: 'asc'|'desc'}|null, columns: list<string>, search: string}
     */
    public function toArray(): array
    {
        return [
            'filters' => array_map(fn (ActiveFilter $filter): array => $filter->toArray(), $this->filters),
            'sort' => $this->sort?->toArray(),
            'columns' => $this->columns,
            'search' => $this->search,
        ];
    }
}
