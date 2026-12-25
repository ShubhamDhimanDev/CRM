<?php

namespace App\Modules\Platform\Queries;

use App\Models\User;
use App\Modules\Platform\Contracts\HasVisibility;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Data\Lists\ActiveFilter;
use App\Modules\Platform\Data\Lists\ListFilter;
use App\Modules\Platform\Data\Lists\ListSchema;
use App\Modules\Platform\Data\Lists\ListSort;
use App\Modules\Platform\Data\Lists\ListState;
use App\Modules\Platform\Data\Lists\ResolvedListState;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Models\SavedView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The query pipeline of every list and CSV export (DES-0005 "Query
 * pipeline"): the model's base query, `visibleTo` with the list's view
 * permission (C9), the list's fixed scope, each filter, the sort ending
 * with the primary key, cursor pagination, and one eager load per shown
 * relation (custom field values of the shown fields only, tags).
 *
 * The address (`filters[i][filter|operator|value]`, `sort=-key`,
 * `columns=a,b`) is read by `resolve()`. An unknown filter, operator,
 * column or sort key, or a value of the wrong shape, is a validation error
 * keyed by the part (`filters.0.operator`, `sort`, `columns`), never
 * ignored. With a saved view (`?view=<id>`) a part that is missing means
 * "as saved" and a part that is present but empty means "none" (no
 * filters, no sort, the default columns); saved parts whose keys no longer
 * resolve are left out and reported as stale instead.
 */
class ListQuery
{
    public const int PER_PAGE = 25;

    /**
     * The most filters one address or view applies.
     */
    public const int MAX_FILTERS = 20;

    /**
     * The most values one list filter takes.
     */
    public const int MAX_VALUES = CustomFieldQuery::MAX_VALUES;

    /**
     * The longest single filter value.
     */
    private const int MAX_VALUE_LENGTH = 255;

    public function __construct(private readonly ListRegistry $lists) {}

    /**
     * Everything a list page sends (`ListPageProps`): the schema, the
     * state, the page of rows, the views the user may open, the open view
     * and the stale keys.
     *
     * @return array{listSchema: array<string, mixed>, listState: array<string, mixed>, rows: array{data: list<array{id: int|string, cells: array<string, mixed>}>, prev_page_url: string|null, next_page_url: string|null}, views: list<array<string, mixed>>, activeView: int|null, staleFilters: list<string>, canShareViews: bool}
     *
     * @throws ValidationException when the address names something the list does not have
     */
    public function page(Request $request, string $listKey, int $perPage = self::PER_PAGE): array
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->lists->canView($user, $listKey), 403);

        $schema = $this->lists->schemaFor($listKey, $user);
        $view = $this->openView($request->query('view'), $user, $listKey);
        $resolved = $this->resolve($schema, $request->query(), $view);
        $cursor = $request->query('cursor');
        $page = $this->paginate($schema, $resolved->state, $user, is_string($cursor) ? $cursor : null, $perPage)
            ->withPath($request->url())
            ->appends(Arr::except($request->query(), 'cursor'));

        return [
            'listSchema' => $schema->toArray($resolved->state),
            'listState' => $resolved->state->toArray(),
            'rows' => $this->rows($schema, $resolved->state, $page),
            'views' => SavedView::query()->scopes(['openableBy' => [$user, $listKey]])->get()->map(fn (SavedView $saved): array => $saved->toListProps())->values()->all(),
            'activeView' => $view?->id,
            'staleFilters' => $resolved->staleKeys,
            'canShareViews' => $user->can(SavedView::SHARE_PERMISSION),
        ];
    }

    /**
     * Reads the list state from an address, on top of a saved view.
     *
     * @param  array<array-key, mixed>  $input  `filters`, `sort`, `columns` and `search` as the address has them
     *
     * @throws ValidationException
     */
    public function resolve(ListSchema $schema, array $input, ?SavedView $view = null): ResolvedListState
    {
        $errors = [];
        $stale = [];

        if (array_key_exists('filters', $input)) {
            $filters = $this->addressFilters($schema, $input['filters'], $errors);
        } elseif ($view !== null) {
            $filters = $this->savedFilters($schema, $view->filters, $stale);
        } else {
            $filters = $schema->defaultFilters;
        }

        if (array_key_exists('sort', $input)) {
            $sort = $this->addressSort($schema, $input['sort'], $errors);
        } elseif ($view !== null) {
            $sort = ListSort::fromArray($view->sort);

            if ($sort !== null && ! ($schema->columns[$sort->column] ?? null)?->sortable()) {
                $stale[] = $sort->column;
                $sort = $schema->defaultSort;
            }
        } else {
            $sort = $schema->defaultSort;
        }

        if (array_key_exists('columns', $input)) {
            $columns = $this->addressColumns($schema, $input['columns'], $errors);
        } elseif ($view !== null) {
            $columns = [];

            foreach ($view->columns as $key) {
                if (isset($schema->columns[$key])) {
                    $columns[] = $key;
                } else {
                    $stale[] = $key;
                }
            }

            $columns = $columns === [] ? $schema->defaultColumns : array_values(array_unique($columns));
        } else {
            $columns = $schema->defaultColumns;
        }

        $search = $schema->definition->searchProvider !== null && is_string($input['search'] ?? null) ? FullTextSearch::clean($input['search']) : '';

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return new ResolvedListState(new ListState($filters, $sort, $columns, $search), array_values(array_unique($stale)));
    }

    /**
     * The list's query for the user and state, without pagination: what an
     * export reads.
     *
     * @return Builder<Model>
     */
    public function query(ListSchema $schema, ListState $state, User $user): Builder
    {
        $definition = $schema->definition;
        $model = new $definition->model;
        $query = $model->newQuery();

        if ($model instanceof HasVisibility) {
            $query->scopes(['visibleTo' => [$user, $definition->viewPermission]]);
        } elseif (! $user->can($definition->viewPermission)) {
            $query->whereRaw('1 = 0');
        }

        if ($definition->scope !== null) {
            ($definition->scope)($query);
        }

        if ($state->search !== '' && $definition->searchProvider !== null) {
            app($definition->searchProvider)->constrain($query, $state->search);
        }

        foreach ($state->filters as $filter) {
            ($schema->filters[$filter->filter]->apply)($query, $filter->operator, $filter->value);
        }

        $direction = 'desc';

        if ($state->sort !== null) {
            $direction = $state->sort->direction;
            $column = $schema->columns[$state->sort->column];
            ($column->sort ?? throw new InvalidArgumentException("Column [{$column->key}] is not sortable."))($query, $direction);
        }

        $key = $model->getQualifiedKeyName();
        $orders = $query->getQuery()->orders ?? [];
        $last = end($orders);

        if (! is_array($last) || ($last['column'] ?? null) !== $key) {
            $query->orderBy($key, $direction);
        }

        return $this->withShownRelations($query, $schema, $state);
    }

    /**
     * One page of the list.
     *
     * @return CursorPaginator<int, Model>
     */
    public function paginate(ListSchema $schema, ListState $state, User $user, ?string $cursor = null, int $perPage = self::PER_PAGE): CursorPaginator
    {
        $page = $this->query($schema, $state, $user)->cursorPaginate($perPage, cursor: $cursor);

        return $page;
    }

    /**
     * The page as `rows`: each record's id and the cells of the shown
     * columns, keyed by column key.
     *
     * @param  CursorPaginator<int, Model>  $page
     * @return array{data: list<array{id: int|string, cells: array<string, mixed>}>, prev_page_url: string|null, next_page_url: string|null}
     */
    public function rows(ListSchema $schema, ListState $state, CursorPaginator $page): array
    {
        $data = [];

        foreach ($page->items() as $record) {
            $data[] = $this->row($schema, $state, $record);
        }

        return [
            'data' => $data,
            'prev_page_url' => $page->previousPageUrl(),
            'next_page_url' => $page->nextPageUrl(),
        ];
    }

    /**
     * @return array{id: int|string, cells: array<string, mixed>}
     */
    public function row(ListSchema $schema, ListState $state, Model $record): array
    {
        $cells = [];

        foreach ($state->columns as $key) {
            $cells[$key] = ($schema->columns[$key]->value)($record);
        }

        $id = $record->getKey();

        return ['id' => is_int($id) || is_string($id) ? $id : (string) $id, 'cells' => $cells];
    }

    /**
     * The saved view named by `?view=`, if the user may open it.
     */
    public function openView(mixed $id, User $user, string $listKey): ?SavedView
    {
        if ($id === null || $id === '') {
            return null;
        }

        $view = is_string($id) && ctype_digit($id) ? SavedView::query()->find((int) $id) : null;

        abort_if($view === null || $view->list_key !== $listKey || ! $view->isVisibleTo($user), 404);

        return $view;
    }

    /**
     * Eager-loads the relations the shown columns read, custom field values
     * limited to the shown fields: one query per relation for the page.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private function withShownRelations(Builder $query, ListSchema $schema, ListState $state): Builder
    {
        $relations = [];
        $values = [];
        $multiValues = [];

        foreach ($state->columns as $key) {
            $column = $schema->columns[$key];
            array_push($relations, ...$column->with);

            if ($column->customField !== null) {
                if ($column->customField->fieldType()->storage() === CustomFieldStorage::Multi) {
                    $multiValues[] = $column->customField->id;
                } else {
                    $values[] = $column->customField->id;
                }
            }
        }

        if ($relations !== []) {
            $query->with(array_values(array_unique($relations)));
        }

        if ($values !== []) {
            $query->with('customFieldValues', fn ($relation) => $relation->whereIn('field_id', $values));
        }

        if ($multiValues !== []) {
            $query->with('customFieldMultiValues', fn ($relation) => $relation->whereIn('field_id', $multiValues));
        }

        return $query;
    }

    /**
     * @param  array<string, array<array-key, mixed>|string>  $errors
     * @return list<ActiveFilter>
     */
    private function addressFilters(ListSchema $schema, mixed $input, array &$errors): array
    {
        if ($input === null || $input === '') {
            return [];
        }

        if (! is_array($input) || ! array_is_list($input) || count($input) > self::MAX_FILTERS) {
            $errors['filters'] = __('Use at most :count filters.', ['count' => self::MAX_FILTERS]);

            return [];
        }

        $filters = [];

        foreach ($input as $index => $entry) {
            $result = $this->parseFilter($schema, $entry);

            if ($result instanceof ActiveFilter) {
                $filters[] = $result;
            } else {
                [$part, $message] = $result;
                $errors["filters.{$index}.{$part}"] = $message;
            }
        }

        return $filters;
    }

    /**
     * @param  array<array-key, mixed>  $saved
     * @param  list<string>  $stale
     * @return list<ActiveFilter>
     */
    private function savedFilters(ListSchema $schema, array $saved, array &$stale): array
    {
        $filters = [];

        foreach (array_slice($saved, 0, self::MAX_FILTERS) as $entry) {
            $result = $this->parseFilter($schema, $entry);

            if ($result instanceof ActiveFilter) {
                $filters[] = $result;
            } else {
                $stale[] = is_array($entry) && is_string($entry['filter'] ?? null) ? $entry['filter'] : 'filters';
            }
        }

        return $filters;
    }

    /**
     * One `{filter, operator, value}`, or the part that is wrong and why.
     *
     * @return ActiveFilter|array{string, string}
     */
    private function parseFilter(ListSchema $schema, mixed $entry): ActiveFilter|array
    {
        $key = is_array($entry) ? ($entry['filter'] ?? null) : null;
        $filter = is_string($key) ? ($schema->filters[$key] ?? null) : null;

        if (! is_array($entry) || $filter === null) {
            return ['filter', __('This filter does not exist.')];
        }

        $operator = is_string($entry['operator'] ?? null) ? FilterOperator::tryFrom($entry['operator']) : null;

        if ($operator === null || ! $filter->supports($operator)) {
            return ['operator', __('This filter cannot be used that way.')];
        }

        $value = $this->value($operator, $entry['value'] ?? null);

        if ($value === false || ! $this->applies($schema, $filter, $operator, $value)) {
            return ['value', __('This value does not suit the filter.')];
        }

        return new ActiveFilter($filter->key, $operator, $value);
    }

    /**
     * The value in the shape the operator takes: none, a `[from, to]` pair,
     * a list, or one string; false when it does not fit.
     *
     * @return string|list<string>|false|null
     */
    private function value(FilterOperator $operator, mixed $value): string|array|false|null
    {
        $text = fn (mixed $item): ?string => (is_string($item) || is_int($item)) && trim((string) $item) !== '' && mb_strlen((string) $item) <= self::MAX_VALUE_LENGTH
            ? trim((string) $item)
            : null;

        switch ($operator) {
            case FilterOperator::Empty:
            case FilterOperator::NotEmpty:
            case FilterOperator::Today:
            case FilterOperator::IsTrue:
            case FilterOperator::IsFalse:
                return null;

            case FilterOperator::Between:
                if (! is_array($value) || ! array_is_list($value) || count($value) !== 2) {
                    return false;
                }

                $pair = [$text($value[0]), $text($value[1])];

                return in_array(null, $pair, true) ? false : $pair;

            case FilterOperator::IsAnyOf:
            case FilterOperator::HasAnyOf:
            case FilterOperator::HasAllOf:
            case FilterOperator::HasNoneOf:
                $items = is_array($value) ? $value : [$value];

                if ($items === [] || count($items) > self::MAX_VALUES) {
                    return false;
                }

                $list = array_map($text, array_values($items));

                return in_array(null, $list, true) ? false : array_values(array_unique($list));

            default:
                return $text($value) ?? false;
        }
    }

    /**
     * Whether the filter accepts the value: it is applied to a throwaway
     * query, and an `InvalidArgumentException` means it does not.
     *
     * @param  string|list<string>|null  $value
     */
    private function applies(ListSchema $schema, ListFilter $filter, FilterOperator $operator, string|array|null $value): bool
    {
        try {
            ($filter->apply)((new $schema->definition->model)->newQuery(), $operator, $value);
        } catch (InvalidArgumentException) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, array<array-key, mixed>|string>  $errors
     */
    private function addressSort(ListSchema $schema, mixed $input, array &$errors): ?ListSort
    {
        if ($input === null || $input === '') {
            return null;
        }

        $sort = is_string($input) ? ListSort::fromQuery($input) : null;

        if ($sort === null || ! ($schema->columns[$sort->column] ?? null)?->sortable()) {
            $errors['sort'] = __('The list cannot be sorted by this column.');

            return $schema->defaultSort;
        }

        return $sort;
    }

    /**
     * @param  array<string, array<array-key, mixed>|string>  $errors
     * @return list<string>
     */
    private function addressColumns(ListSchema $schema, mixed $input, array &$errors): array
    {
        if ($input === null || $input === '') {
            return $schema->defaultColumns;
        }

        $keys = is_string($input) ? explode(',', $input) : (is_array($input) ? $input : null);
        $columns = [];

        foreach ($keys ?? [null] as $key) {
            if (! is_string($key) || ! isset($schema->columns[trim($key)])) {
                $errors['columns'] = __('One of the columns does not exist.');

                return $schema->defaultColumns;
            }

            $columns[] = trim($key);
        }

        return array_values(array_unique($columns));
    }
}
