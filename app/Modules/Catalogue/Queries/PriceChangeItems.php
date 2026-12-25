<?php

namespace App\Modules\Catalogue\Queries;

use App\Models\User;
use App\Modules\Catalogue\Data\PriceAdjustment;
use App\Modules\Catalogue\Enums\PriceOperation;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Data\Lists\ActiveFilter;
use App\Modules\Platform\Data\Lists\ListState;
use App\Modules\Platform\Queries\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * The items a bulk price change is about: those the catalogue list shows
 * with the same filters and search, as far as they have the price it
 * changes.
 */
class PriceChangeItems
{
    public function __construct(
        private readonly ListRegistry $lists,
        private readonly ListQuery $listQuery,
    ) {}

    /**
     * What the change keeps of the list: its filters and its search.
     *
     * @param  array<array-key, mixed>  $filters  As the list's address has them; an empty list means every item
     * @return array{filters: list<array{filter: string, operator: string, value?: string|list<string>}>, search: string}
     *
     * @throws ValidationException keyed `filters…` when the list has no such filter
     */
    public function selection(User $user, array $filters, string $search): array
    {
        $state = $this->state($user, $filters, $search);

        return [
            'filters' => array_map(fn (ActiveFilter $filter): array => $filter->toArray(), $state->filters),
            'search' => $state->search,
        ];
    }

    /**
     * Without an order.
     *
     * @param  array<array-key, mixed>  $selection  As `selection()` made it
     * @return Builder<CatalogueItem>
     *
     * @throws ValidationException keyed `filters…` when a filter is gone or the user may not use it
     */
    public function query(User $user, array $selection, PriceAdjustment $adjustment): Builder
    {
        $filters = $selection['filters'] ?? [];
        $search = $selection['search'] ?? '';
        $state = $this->state($user, is_array($filters) ? $filters : [], is_string($search) ? $search : '');
        $listed = $this->listQuery->query($this->lists->schemaFor(ItemList::KEY, $user), $state, $user)
            ->reorder()
            ->select('catalogue_items.id');

        return CatalogueItem::query()
            ->whereIn('id', $listed)
            ->when($adjustment->operation !== PriceOperation::Set, fn (Builder $query): Builder => $query->whereNotNull($adjustment->target->column()));
    }

    /**
     * @param  array<array-key, mixed>  $filters
     *
     * @throws ValidationException
     */
    private function state(User $user, array $filters, string $search): ListState
    {
        $state = $this->listQuery->resolve($this->lists->schemaFor(ItemList::KEY, $user), ['filters' => $filters, 'search' => $search])->state;

        return new ListState($state->filters, null, [], $state->search);
    }
}
