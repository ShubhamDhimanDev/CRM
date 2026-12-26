<?php

namespace App\Modules\Platform\Database\PackSeeders;

use App\Modules\Platform\Actions\CreateSavedView;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Contracts\PackSectionSeeder;
use App\Modules\Platform\Data\Lists\ActiveFilter;
use App\Modules\Platform\Data\Lists\ListSort;
use App\Modules\Platform\Data\Lists\ListState;
use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\SeededRecord;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\SavedViewVisibility;
use App\Modules\Platform\Models\SavedView;
use App\Modules\Platform\PlatformModule;
use Illuminate\Validation\Rule;

/**
 * The `saved_views` pack section (DES-0006, DES-0005 "Saved views"): shared
 * views of the module lists, record key = `<list key>:<view key>`.
 *
 * A view that names a list, column or filter no module has registered yet is
 * pending. A view with the same key on the list is adopted.
 */
class SavedViewsSeeder implements PackSectionSeeder
{
    public function __construct(
        private readonly ListRegistry $lists,
        private readonly CreateSavedView $createSavedView,
    ) {}

    public static function section(): string
    {
        return 'saved_views';
    }

    public static function module(): string
    {
        return PlatformModule::key();
    }

    public function rules(): array
    {
        return [
            'key' => ['max:64', 'regex:/^[a-z][a-z0-9_]*$/'],
            'list' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:100'],
            'filters' => ['present', 'array', 'list'],
            'filters.*.filter' => ['required', 'string'],
            'filters.*.operator' => ['required', Rule::enum(FilterOperator::class)],
            'columns' => ['required', 'array', 'list'],
            'columns.*' => ['string'],
            'sort' => ['nullable', 'array:column,direction'],
            'sort.column' => ['required_with:sort', 'string'],
            'sort.direction' => ['required_with:sort', 'in:asc,desc'],
        ];
    }

    public function recordKey(array $item): string
    {
        return $item['list'].':'.$item['key'];
    }

    public function pendingReason(array $item): ?string
    {
        $listKey = (string) $item['list'];

        if (! $this->lists->has($listKey)) {
            return "list [{$listKey}] does not exist yet";
        }

        $state = $this->state($item);
        $filters = $this->lists->allFilters($listKey);
        $columns = $this->lists->allColumns($listKey);

        foreach ($state->filters as $filter) {
            if (! ($filters[$filter->filter] ?? null)?->supports($filter->operator)) {
                return "list [{$listKey}] has no filter [{$filter->filter}] with [{$filter->operator->value}] yet";
            }
        }

        foreach ($state->columns as $column) {
            if (! isset($columns[$column])) {
                return "list [{$listKey}] has no column [{$column}] yet";
            }
        }

        if ($state->sort !== null && ! ($columns[$state->sort->column] ?? null)?->sortable()) {
            return "list [{$listKey}] cannot be sorted by [{$state->sort->column}] yet";
        }

        return null;
    }

    public function find(array $item): ?SeededRecord
    {
        $view = SavedView::query()->where('list_key', $item['list'])->where('key', $item['key'])->first();

        return $view === null ? null : SeededRecord::of($view);
    }

    public function create(array $item, PackContext $context): SeededRecord
    {
        return SeededRecord::of($this->createSavedView->handle(
            null,
            (string) $item['list'],
            (string) $item['name'],
            SavedViewVisibility::Shared,
            $this->state($item),
            key: (string) $item['key'],
        ));
    }

    /**
     * @param  array<string, mixed>  $item  An item that passed `rules()`
     */
    private function state(array $item): ListState
    {
        /** @var list<array{filter: string, operator: string, value?: string|list<string>}> $filters */
        $filters = $item['filters'];
        /** @var list<string> $columns */
        $columns = $item['columns'];
        /** @var array{column: string, direction: 'asc'|'desc'}|null $sort */
        $sort = $item['sort'] ?? null;

        return new ListState(
            array_map(fn (array $filter): ActiveFilter => new ActiveFilter($filter['filter'], FilterOperator::from($filter['operator']), $filter['value'] ?? null), $filters),
            ListSort::fromArray($sort),
            $columns,
        );
    }
}
