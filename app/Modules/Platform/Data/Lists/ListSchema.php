<?php

namespace App\Modules\Platform\Data\Lists;

/**
 * The columns and filters of a list that one user may use now (DES-0005
 * "List registry" `schemaFor`): the owner's, the custom field and tag ones,
 * and those of enabled contributing modules, less any the user lacks the
 * permission for. Sent to the page as `listSchema`.
 */
final readonly class ListSchema
{
    /**
     * @param  array<string, ListColumn>  $columns  Keyed by column key
     * @param  array<string, ListFilter>  $filters  Keyed by filter key
     * @param  list<string>  $defaultColumns  Only columns the user has
     * @param  list<ActiveFilter>  $defaultFilters  Only filters the user has
     */
    public function __construct(
        public ListDefinition $definition,
        public array $columns,
        public array $filters,
        public array $defaultColumns,
        public ?ListSort $defaultSort,
        public array $defaultFilters = [],
    ) {}

    public function key(): string
    {
        return $this->definition->key;
    }

    /**
     * The defaults: the default filters (usually none), sort and columns.
     */
    public function defaultState(): ListState
    {
        return new ListState($this->defaultFilters, $this->defaultSort, $this->defaultColumns);
    }

    /**
     * Filter options include the labels of the values the state's filters
     * name, for filters whose options are searched for (tags, users).
     *
     * @return array{key: string, searchable: bool, columns: list<array{key: string, label: string, type: string, sortable: bool}>, filters: list<array{key: string, label: string, type: string, operators: list<string>, options: list<array{value: string, label: string}>|null}>, defaultColumns: list<string>, defaultSort: array{column: string, direction: 'asc'|'desc'}|null, defaultFilters: list<array{filter: string, operator: string, value?: string|list<string>}>}
     */
    public function toArray(?ListState $state = null): array
    {
        $activeValues = [];

        foreach ($state->filters ?? [] as $filter) {
            foreach ((array) $filter->value as $value) {
                $activeValues[$filter->filter][] = $value;
            }
        }

        return [
            'key' => $this->key(),
            'searchable' => $this->definition->searchProvider !== null,
            'columns' => array_values(array_map(fn (ListColumn $column): array => $column->toArray(), $this->columns)),
            'filters' => array_values(array_map(fn (ListFilter $filter): array => $filter->toArray($activeValues[$filter->key] ?? []), $this->filters)),
            'defaultColumns' => $this->defaultColumns,
            'defaultSort' => $this->defaultSort?->toArray(),
            'defaultFilters' => array_map(fn (ActiveFilter $filter): array => $filter->toArray(), $this->defaultFilters),
        ];
    }
}
