<?php

namespace App\Modules\Platform\Contracts;

use App\Models\User;
use App\Modules\Platform\Data\Lists\ActiveFilter;
use App\Modules\Platform\Data\Lists\ListColumn;
use App\Modules\Platform\Data\Lists\ListContribution;
use App\Modules\Platform\Data\Lists\ListDefinition;
use App\Modules\Platform\Data\Lists\ListFilter;
use App\Modules\Platform\Data\Lists\ListSchema;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\ListFieldType;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Platform\Models\Tag;
use App\Modules\Platform\Queries\CustomFieldQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The install's lists (DES-0005 C8, "List registry"): every module list,
 * export and saved view reads its columns and filters here.
 *
 * Bound as a singleton by Platform. The owning module calls `define()` from
 * its service provider's `boot()`; other modules (and extensions) call
 * `contribute()`, before or after the definition. `schemaFor()` resolves
 * what one user may use: the owner's columns and filters, `cf.<key>`
 * columns and filters for each active custom field and the `tags` column
 * and filter when the record type takes them (DES-0005 C5), and the
 * contributions of enabled modules, less those the user lacks the
 * permission for. Keys are unique within a list; a clash is a
 * `LogicException` when the schema is resolved.
 */
final class ListRegistry
{
    /**
     * `<module>.<name>`, such as `pipelines.deals`.
     */
    private const string KEY_PATTERN = '/^(?:[a-z][a-z0-9]*(?:_[a-z0-9]+)*|ext-[a-z0-9]+(?:-[a-z0-9]+)*)\.[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/';

    /**
     * The custom field key prefix of columns and filters.
     */
    public const string CUSTOM_FIELD_PREFIX = 'cf.';

    /**
     * The key of the tag column and filter.
     */
    public const string TAGS = 'tags';

    /**
     * @var array<string, ListDefinition>
     */
    private array $definitions = [];

    /**
     * @var array<string, list<ListContribution>>
     */
    private array $contributions = [];

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly RecordTypeRegistry $recordTypes,
    ) {}

    /**
     * Declares a list.
     *
     * @throws InvalidArgumentException when the key is malformed or taken, a key repeats, or a default column, the default sort or a default filter does not exist
     */
    public function define(ListDefinition $definition): void
    {
        if (preg_match(self::KEY_PATTERN, $definition->key) !== 1 || strlen($definition->key) > 100) {
            throw new InvalidArgumentException("List key [{$definition->key}] must be `<module>.<name>` in snake case, at most 100 characters.");
        }

        if (isset($this->definitions[$definition->key])) {
            throw new InvalidArgumentException("List [{$definition->key}] is already defined.");
        }

        $columns = $this->keyed($definition->key, $definition->columns);
        $filters = $this->keyed($definition->key, $definition->filters);

        foreach ($definition->defaultFilters as $default) {
            if (! ($filters[$default->filter] ?? null)?->supports($default->operator)) {
                throw new InvalidArgumentException("Default filter [{$default->filter}] of list [{$definition->key}] is not one of its filters with the [{$default->operator->value}] operator.");
            }
        }

        foreach ($definition->defaultColumns as $key) {
            if (! isset($columns[$key])) {
                throw new InvalidArgumentException("Default column [{$key}] of list [{$definition->key}] is not one of its columns.");
            }
        }

        $sort = $definition->defaultSort;

        if ($sort !== null && ! ($columns[$sort->column] ?? null)?->sortable()) {
            throw new InvalidArgumentException("Default sort [{$sort->column}] of list [{$definition->key}] is not a sortable column.");
        }

        $this->definitions[$definition->key] = $definition;
    }

    /**
     * Adds columns and filters to a list, defined now or later.
     */
    public function contribute(string $listKey, ListContribution $contribution): void
    {
        $this->contributions[$listKey][] = $contribution;
    }

    public function has(string $key): bool
    {
        return isset($this->definitions[$key]);
    }

    /**
     * @throws InvalidArgumentException when the list is not defined
     */
    public function definition(string $key): ListDefinition
    {
        return $this->definitions[$key] ?? throw new InvalidArgumentException("List [{$key}] is not defined.");
    }

    /**
     * Whether the user may open the list: its module is enabled and the user
     * holds the view permission (any scope of it, for a scoped model).
     */
    public function canView(User $user, string $key): bool
    {
        $definition = $this->definitions[$key] ?? null;

        if ($definition === null || ! $this->modules->isEnabled($definition->module())) {
            return false;
        }

        if (is_subclass_of($definition->model, HasVisibility::class)) {
            return app(RecordVisibility::class)->scopeFor($user, $definition->viewPermission) !== null;
        }

        return $user->can($definition->viewPermission);
    }

    /**
     * The columns and filters the user may use now.
     *
     * @throws InvalidArgumentException when the list is not defined
     */
    public function schemaFor(string $key, User $user): ListSchema
    {
        $definition = $this->definition($key);
        $allowed = fn (ListColumn|ListFilter $item): bool => $item->permission === null || $user->can($item->permission);
        $items = $this->items($key, enabledOnly: true);
        $columns = array_filter($this->keyed($key, $items['columns']), $allowed);
        $filters = array_filter($this->keyed($key, $items['filters']), $allowed);
        $sort = $definition->defaultSort;

        return new ListSchema(
            definition: $definition,
            columns: $columns,
            filters: $filters,
            defaultColumns: array_values(array_filter($definition->defaultColumns, fn (string $column): bool => isset($columns[$column]))),
            defaultSort: $sort !== null && isset($columns[$sort->column]) ? $sort : null,
            defaultFilters: array_values(array_filter($definition->defaultFilters, fn (ActiveFilter $filter): bool => isset($filters[$filter->filter]))),
        );
    }

    /**
     * Every column of the list by key: also those of switched-off modules,
     * and whoever may see it.
     *
     * @return array<string, ListColumn>
     *
     * @throws InvalidArgumentException when the list is not defined
     */
    public function allColumns(string $key): array
    {
        return $this->keyed($key, $this->items($key, enabledOnly: false)['columns']);
    }

    /**
     * Every filter of the list by key: also those of switched-off modules,
     * and whoever may use it.
     *
     * @return array<string, ListFilter>
     *
     * @throws InvalidArgumentException when the list is not defined
     */
    public function allFilters(string $key): array
    {
        return $this->keyed($key, $this->items($key, enabledOnly: false)['filters']);
    }

    /**
     * The list's own columns and filters, then those of its custom fields,
     * its tags and the other modules.
     *
     * @return array{columns: list<ListColumn>, filters: list<ListFilter>}
     */
    private function items(string $key, bool $enabledOnly): array
    {
        $definition = $this->definition($key);
        $columns = $definition->columns;
        $filters = $definition->filters;

        $alias = (new $definition->model)->getMorphClass();
        $recordType = $this->recordTypes->get($alias);

        if ($recordType?->customFields === true) {
            foreach (app(CustomFields::class)->definitions($alias) as $field) {
                $columns[] = $this->customFieldColumn($field);
                $filters[] = $this->customFieldFilter($field);
            }
        }

        if ($recordType?->tags === true) {
            $columns[] = $this->tagColumn();
            $filters[] = $this->tagFilter();
        }

        foreach ($this->contributions[$key] ?? [] as $contribution) {
            if (! $enabledOnly || $this->modules->isEnabled($contribution->module)) {
                array_push($columns, ...$contribution->columns);
                array_push($filters, ...$contribution->filters);
            }
        }

        return ['columns' => $columns, 'filters' => $filters];
    }

    /**
     * @template TItem of ListColumn|ListFilter
     *
     * @param  list<TItem>  $items
     * @return array<string, TItem>
     *
     * @throws \LogicException when a key repeats
     */
    private function keyed(string $listKey, array $items): array
    {
        $keyed = [];

        foreach ($items as $item) {
            if (isset($keyed[$item->key])) {
                throw new \LogicException("List [{$listKey}] has two columns or two filters with the key [{$item->key}].");
            }

            $keyed[$item->key] = $item;
        }

        return $keyed;
    }

    private function customFieldType(CustomField $field): ListFieldType
    {
        $type = $field->fieldType();

        return match ($type->storage()) {
            CustomFieldStorage::String => $type->usesOptions() ? ListFieldType::Select : ListFieldType::Text,
            CustomFieldStorage::Number => ListFieldType::Number,
            CustomFieldStorage::Date => ListFieldType::Date,
            CustomFieldStorage::Boolean => ListFieldType::Boolean,
            CustomFieldStorage::Multi => ListFieldType::Multi,
        };
    }

    /**
     * A custom field's cell: option labels for select types, the PHP value
     * otherwise. Reads the values `ListQuery` eager-loaded for the page.
     */
    private function customFieldColumn(CustomField $field): ListColumn
    {
        $type = $field->fieldType();
        $storage = $type->storage();

        return new ListColumn(
            key: self::CUSTOM_FIELD_PREFIX.$field->key,
            label: $field->label,
            type: $this->customFieldType($field),
            value: function (Model $record) use ($field, $type): mixed {
                $value = app(CustomFieldQuery::class)->loadedValue($record, $field);

                if ($value === null || $value === []) {
                    return null;
                }

                if ($type->usesOptions()) {
                    return array_map(
                        fn (mixed $option): array => ['label' => $field->optionLabel((string) $option) ?? (string) $option],
                        is_array($value) ? array_values($value) : [$value],
                    );
                }

                return ListColumn::cell($value);
            },
            sort: $storage === CustomFieldStorage::Multi
                ? null
                : fn (Builder $query, string $direction): Builder => app(CustomFieldQuery::class)->sort($query, $field->key, $direction),
            customField: $field,
        );
    }

    private function customFieldFilter(CustomField $field): ListFilter
    {
        $options = null;

        if ($field->fieldType()->usesOptions()) {
            $options = [];

            foreach ($field->optionValues() as $value) {
                $options[] = ['value' => $value, 'label' => $field->optionLabel($value) ?? $value];
            }
        }

        return new ListFilter(
            key: self::CUSTOM_FIELD_PREFIX.$field->key,
            label: $field->label,
            type: $this->customFieldType($field),
            operators: $field->fieldType()->operators(),
            apply: fn (Builder $query, FilterOperator $operator, string|array|null $value): Builder => app(CustomFieldQuery::class)->filter($query, $field->key, $operator, $value),
            options: $options,
        );
    }

    private function tagColumn(): ListColumn
    {
        return new ListColumn(
            key: self::TAGS,
            label: __('Tags'),
            type: ListFieldType::Tag,
            value: function (Model $record): ?array {
                $tags = $record->getRelationValue('tags');
                $labels = [];

                foreach ($tags instanceof Collection ? $tags : [] as $tag) {
                    if ($tag instanceof Tag) {
                        $labels[] = ['label' => $tag->name, 'colour' => $tag->colour];
                    }
                }

                return $labels === [] ? null : $labels;
            },
            with: ['tags'],
        );
    }

    /**
     * Tags are named by id; only the tags the active filter names are sent
     * as options, the rest are searched for.
     */
    private function tagFilter(): ListFilter
    {
        return new ListFilter(
            key: self::TAGS,
            label: __('Tags'),
            type: ListFieldType::Tag,
            operators: [FilterOperator::HasAnyOf, FilterOperator::HasAllOf, FilterOperator::HasNoneOf, FilterOperator::Empty, FilterOperator::NotEmpty],
            apply: function (Builder $query, FilterOperator $operator, string|array|null $value): Builder {
                $ids = [];

                foreach ((array) $value as $id) {
                    if (! ctype_digit($id)) {
                        throw new InvalidArgumentException('A tag filter needs a list of tag ids.');
                    }

                    $ids[] = (int) $id;
                }

                return $query->scopes(['whereTags' => [$operator, $ids]]);
            },
            options: $this->tagOptions(...),
        );
    }

    /**
     * The tags the active filter names, as options.
     *
     * @param  list<string>  $ids
     * @return list<array{value: string, label: string}>
     */
    private function tagOptions(array $ids): array
    {
        $options = [];
        $tags = Tag::query()
            ->whereIn('id', array_map(intval(...), array_filter($ids, ctype_digit(...))))
            ->orderBy('name')
            ->get(['id', 'name']);

        foreach ($tags as $tag) {
            $options[] = ['value' => (string) $tag->id, 'label' => $tag->name];
        }

        return $options;
    }
}
