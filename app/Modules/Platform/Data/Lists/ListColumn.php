<?php

namespace App\Modules\Platform\Data\Lists;

use App\Modules\Platform\Enums\ListFieldType;
use App\Modules\Platform\Models\CustomField;
use BackedEnum;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Stringable;

/**
 * A column a list offers (DES-0005 "List registry"), addressed by a stable
 * key.
 *
 * `value` turns a row's model into the cell value the data table expects
 * (a string, number, boolean, list of `{label, colour}` or null); `with`
 * names the relations it reads, eager-loaded for the page only when the
 * column is shown. `sort`, when set, orders the query in a direction;
 * `ListQuery` adds the primary key as the tie-breaker. Custom field columns
 * carry their `customField`, so the page loads only the shown fields'
 * values.
 */
final readonly class ListColumn
{
    /**
     * @param  Closure(Model): mixed  $value
     * @param  Closure(Builder<Model>, 'asc'|'desc'): mixed|null  $sort
     * @param  list<string>  $with
     */
    public function __construct(
        public string $key,
        public string $label,
        public ListFieldType $type,
        public Closure $value,
        public ?Closure $sort = null,
        public array $with = [],
        public ?string $permission = null,
        public ?CustomField $customField = null,
    ) {}

    /**
     * A column of one of the model's own attributes. A nullable column sorts
     * with the NULL-safe technique of `nullSafeSort()`.
     */
    public static function attribute(
        string $key,
        string $label,
        ListFieldType $type = ListFieldType::Text,
        ?string $attribute = null,
        bool $sortable = true,
        bool $nullable = false,
        ?string $permission = null,
    ): self {
        $attribute ??= $key;

        return new self(
            key: $key,
            label: $label,
            type: $type,
            value: fn (Model $record): mixed => self::cell($record->getAttribute($attribute)),
            sort: match (true) {
                ! $sortable => null,
                $nullable => self::nullSafeSort($attribute, $type),
                default => self::plainSort($attribute),
            },
            permission: $permission,
        );
    }

    /**
     * A column showing one attribute of a related record, such as the
     * owner's or the stage's name; not sortable. Text columns show the
     * plain text, other types a label (a badge). The relation is eager
     * loaded only while the column is shown.
     */
    public static function relation(string $key, string $label, ListFieldType $type, string $relation, string $attribute = 'name', ?string $permission = null): self
    {
        return new self(
            key: $key,
            label: $label,
            type: $type,
            value: function (Model $record) use ($relation, $attribute, $type): string|array|null {
                $related = $record->getRelationValue($relation);
                $text = $related instanceof Model ? $related->getAttribute($attribute) : null;

                if (! is_string($text)) {
                    return null;
                }

                return $type === ListFieldType::Text ? $text : [['label' => $text]];
            },
            with: [$relation],
            permission: $permission,
        );
    }

    /**
     * Sorts by a nullable column the way custom fields sort (DES-0005
     * "Value storage and query notes"): rows without a value last in both
     * directions, then the value. Two aliased expressions are selected so
     * `cursorPaginate()` can compare them; a NULL never reaches the cursor.
     *
     * @return Closure(Builder<Model>, 'asc'|'desc'): Builder<Model>
     */
    public static function nullSafeSort(string $attribute, ListFieldType $type): Closure
    {
        /**
         * @param  Builder<Model>  $query
         * @param  'asc'|'desc'  $direction
         * @return Builder<Model>
         */
        return function (Builder $query, string $direction) use ($attribute, $type): Builder {
            $column = $query->getQuery()->getGrammar()->wrap($query->qualifyColumn($attribute));
            $fallback = match ($type) {
                ListFieldType::Number, ListFieldType::Money, ListFieldType::Boolean => '0',
                ListFieldType::Date => "'0001-01-01'",
                default => "''",
            };

            if ($query->getQuery()->columns === null) {
                $query->select($query->qualifyColumn('*'));
            }

            return $query
                ->addSelect(SortExpression::emptyFlag($column))
                ->addSelect(SortExpression::value($column, $fallback))
                ->orderBy('list_sort_empty')
                ->orderBy('list_sort_value', $direction === 'desc' ? 'desc' : 'asc');
        };
    }

    /**
     * Sorts by a column that is never NULL.
     *
     * @return Closure(Builder<Model>, 'asc'|'desc'): Builder<Model>
     */
    public static function plainSort(string $attribute): Closure
    {
        /**
         * @param  Builder<Model>  $query
         * @param  'asc'|'desc'  $direction
         * @return Builder<Model>
         */
        return fn (Builder $query, string $direction): Builder => $query->orderBy($query->qualifyColumn($attribute), $direction === 'desc' ? 'desc' : 'asc');
    }

    /**
     * A plain value as a cell: dates as ISO 8601, enums by value, other
     * objects as strings.
     */
    public static function cell(mixed $value): mixed
    {
        return match (true) {
            $value === null, is_scalar($value), is_array($value) => $value,
            $value instanceof CarbonInterface => $value->toIso8601String(),
            $value instanceof BackedEnum => $value->value,
            $value instanceof Stringable => (string) $value,
            default => null,
        };
    }

    public function sortable(): bool
    {
        return $this->sort !== null;
    }

    /**
     * @return array{key: string, label: string, type: string, sortable: bool}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type->value,
            'sortable' => $this->sortable(),
        ];
    }
}
