<?php

namespace App\Modules\Platform\Data\Lists;

use App\Modules\Platform\Contracts\SearchProvider;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A list a module owns (DES-0005 "List registry"): its key (`<module>.<name>`,
 * such as `pipelines.deals`), the model it lists, the view permission, its
 * own columns and filters, and what it shows before the user changes
 * anything.
 *
 * For a model with `HasVisibility` the permission is the scoped ability
 * without a scope (`pipelines.deal.view`) and `visibleTo` limits the rows;
 * otherwise it is a plain permission. `scope`, when set, adds a fixed
 * condition to every query of the list. Custom field and tag columns and
 * filters are added by the registry when the model's record type takes
 * them; other modules add theirs with `ListRegistry::contribute()`.
 */
final readonly class ListDefinition
{
    /**
     * @param  class-string<Model>  $model
     * @param  list<ListColumn>  $columns
     * @param  list<ListFilter>  $filters
     * @param  list<string>  $defaultColumns
     * @param  Closure(Builder<Model>): mixed|null  $scope
     * @param  list<ActiveFilter>  $defaultFilters  Applied when the address names no filters and no saved view is open, for example open deals only
     * @param  class-string<SearchProvider>|null  $searchProvider  What the list's search box uses; null for a list without one
     * @param  string|null  $exportPermission  What exporting the list as CSV needs, a scoped ability for a model with `HasVisibility`; null for a list without an export
     */
    public function __construct(
        public string $key,
        public string $model,
        public string $viewPermission,
        public array $columns,
        public array $filters,
        public array $defaultColumns,
        public ?ListSort $defaultSort = null,
        public ?Closure $scope = null,
        public array $defaultFilters = [],
        public ?string $searchProvider = null,
        public ?string $exportPermission = null,
    ) {}

    /**
     * The key of the module that owns the list.
     */
    public function module(): string
    {
        return explode('.', $this->key, 2)[0];
    }
}
