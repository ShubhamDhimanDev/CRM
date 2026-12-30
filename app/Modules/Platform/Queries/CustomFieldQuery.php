<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Contracts\Concerns\HasCustomFields;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\CustomFieldTypes\DateType;
use App\Modules\Platform\Contracts\CustomFieldTypes\NumberType;
use App\Modules\Platform\Contracts\CustomFieldTypes\TextType;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Platform\Models\CustomFieldMultiValue;
use App\Modules\Platform\Models\CustomFieldValue;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Filters and sorts any custom-field-enabled model by its custom fields
 * (DES-0005 "Value storage and query notes", "Query pipeline" steps 3-4).
 *
 * Filters are correlated `EXISTS` / `NOT EXISTS` subqueries on the value
 * tables, always with `field_id = ?`, so they probe the unique
 * (`field_id`, `entity_id`) and the typed (`field_id`, `value_*`,
 * `entity_id`) indexes; no JSON paths (ADR-0007). Text comparisons use
 * `LIKE` with escaped wildcards: case-insensitive on MySQL, ASCII
 * case-insensitive on SQLite. Option values (select types) compare exactly.
 *
 * Operator meanings, by storage:
 *
 * | Operator                         | Matches                                                                 |
 * | -------------------------------- | ----------------------------------------------------------------------- |
 * | `empty` / `not_empty`            | no stored value / a stored value                                        |
 * | `not_equals`                     | records without that value, including records with no value             |
 * | `between`                        | both bounds inclusive (`[from, to]`)                                    |
 * | `today`, `last_days`, `next_days`| in the install timezone; `last_days` N is today and the N - 1 days before it, `next_days` N is today and the N - 1 days after |
 * | `is_false`                       | a stored `false` only; records with no value match `empty`              |
 * | `has_none_of`                    | records without any of the options, including records with none        |
 *
 * Sorting left-joins the field's value row and selects two aliased
 * expressions without bindings (an empty flag and the typed value), so
 * `cursorPaginate()` works; records without a value sort last in both
 * directions, and the primary key breaks ties.
 *
 * Only active (not archived) fields filter or sort, and only with an
 * operator their type supports; anything else is an
 * `InvalidArgumentException`, so callers validate request input first (the
 * list registry reports such filters as stale). Visibility (`visibleTo`)
 * and authorization are the caller's job.
 */
class CustomFieldQuery
{
    /**
     * The escape character of every `LIKE` pattern (see `like()`); `!`
     * instead of a backslash, which SQLite and MySQL quote differently.
     */
    private const string LIKE_ESCAPE = '!';

    /**
     * The most values one `is_any_of` / `has_*_of` filter takes.
     */
    public const int MAX_VALUES = 200;

    /**
     * The widest `last_days` / `next_days` window.
     */
    public const int MAX_DAYS = 3660;

    public function __construct(
        private readonly CustomFields $customFields,
        private readonly Settings $settings,
    ) {}

    /**
     * Limits the query to records whose custom field matches.
     *
     * | Storage         | Value                                                                           |
     * | --------------- | ------------------------------------------------------------------------------- |
     * | text            | a string                                                                        |
     * | select          | an option value; a list of them for `is_any_of`                                 |
     * | number          | an int or numeric string; `[from, to]` for `between`                            |
     * | date            | a `Y-m-d` string; `[from, to]` for `between`; a whole number of days for `last_days`/`next_days` |
     * | multi-select    | a list of option values                                                         |
     * | any `empty`, `not_empty`, `today`, `is_true`, `is_false` | ignored                                 |
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query  A query of a model that uses `HasCustomFields`
     * @return Builder<TModel>
     *
     * @throws InvalidArgumentException when the field is unknown or archived, the operator is not supported by its type, or the value has the wrong shape
     */
    public function filter(Builder $query, string $key, FilterOperator $operator, mixed $value = null): Builder
    {
        $field = $this->resolveField($query->getModel(), $key);
        $type = $field->fieldType();

        if (! in_array($operator, $type->operators(), true)) {
            throw new InvalidArgumentException("Custom field [{$field->entity}.{$key}] of type [{$type->key()}] does not support the [{$operator->value}] operator.");
        }

        $storage = $type->storage();

        if ($operator === FilterOperator::Empty) {
            return $query->whereNotExists($this->valueRows($query->getModel(), $field));
        }

        if ($operator === FilterOperator::NotEmpty) {
            return $query->whereExists($this->valueRows($query->getModel(), $field));
        }

        if ($storage === CustomFieldStorage::Multi) {
            return $this->filterMulti($query, $field, $operator, $value);
        }

        $column = $storage->column() ?? throw new InvalidArgumentException("Custom field storage [{$storage->value}] has no value column.");
        $qualified = 'cff.'.$column;

        $match = match ($storage) {
            CustomFieldStorage::String => $this->stringCondition($field, $operator, $value),
            CustomFieldStorage::Number => $this->numberCondition($field, $operator, $value),
            CustomFieldStorage::Date => $this->dateCondition($field, $qualified, $operator, $value),
            CustomFieldStorage::Boolean => $this->booleanCondition($field, $qualified, $operator),
        };

        $rows = function (QueryBuilder $rows) use ($query, $field, $match): void {
            $this->valueRows($query->getModel(), $field)($rows);
            $match($rows);
        };

        return $operator === FilterOperator::NotEquals
            ? $query->whereNotExists($rows)
            : $query->whereExists($rows);
    }

    /**
     * Orders the query by a custom field: records without a value last in
     * both directions, then the value, then the primary key. Multi-select
     * fields do not sort.
     *
     * Adds `<table>.*` when the query selects nothing yet, plus the two
     * aliased sort expressions `cf_sort_empty` and `cf_sort_value`, so call
     * it once per query, after any `select()` and before `cursorPaginate()`.
     *
     * The value row is joined as a subquery whose columns all start with
     * `cf_sort_`, so other conditions may still name the record's own `id`
     * or `created_at` without the table.
     *
     * Numbers are wrapped in a CAST: `cursorPaginate()` binds the last
     * row's value back as a string, and only an expression with a numeric
     * type makes SQLite compare it as a number.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query  A query of a model that uses `HasCustomFields`
     * @param  string  $direction  `asc` or `desc`
     * @return Builder<TModel>
     *
     * @throws InvalidArgumentException when the field is unknown, archived or multi-select, or the direction is not `asc`/`desc`
     */
    public function sort(Builder $query, string $key, string $direction = 'asc'): Builder
    {
        $direction = strtolower($direction);

        if (! in_array($direction, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException("Sort direction must be `asc` or `desc`, [{$direction}] given.");
        }

        $model = $query->getModel();
        $field = $this->resolveField($model, $key);
        $storage = $field->fieldType()->storage();

        if ($storage === CustomFieldStorage::Multi) {
            throw new InvalidArgumentException("Custom field [{$field->entity}.{$key}] is multi-select and cannot be sorted.");
        }

        if ($query->getQuery()->columns === null) {
            $query->select($model->qualifyColumn('*'));
        }

        $values = CustomFieldValue::query()
            ->select(['entity_id as cf_sort_entity_id', $storage->column().' as cf_sort_stored'])
            ->where('field_id', $field->id);

        return $query
            ->leftJoinSub($values, 'cf_sort', 'cf_sort.cf_sort_entity_id', '=', $model->getQualifiedKeyName())
            ->selectRaw('(CASE WHEN cf_sort.cf_sort_entity_id IS NULL THEN 1 ELSE 0 END) as cf_sort_empty')
            ->selectRaw(match ($storage) {
                CustomFieldStorage::String => "COALESCE(cf_sort.cf_sort_stored, '') as cf_sort_value",
                CustomFieldStorage::Number => 'CAST(COALESCE(cf_sort.cf_sort_stored, 0) AS DECIMAL(20, 6)) as cf_sort_value',
                CustomFieldStorage::Date => "COALESCE(cf_sort.cf_sort_stored, '0001-01-01') as cf_sort_value",
                CustomFieldStorage::Boolean => 'COALESCE(cf_sort.cf_sort_stored, 0) as cf_sort_value',
            })
            ->orderBy('cf_sort_empty')
            ->orderBy('cf_sort_value', $direction)
            ->orderBy($model->getQualifiedKeyName(), $direction);
    }

    /**
     * The field's PHP value from the record's already loaded
     * `customFieldValues` / `customFieldMultiValues`, as the list page
     * eager-loads them (DES-0005 "Query pipeline" step 6); null, or an
     * empty list for multi-select, when the record has none loaded.
     */
    public function loadedValue(Model $record, CustomField $field): mixed
    {
        $type = $field->fieldType();
        $storage = $type->storage();

        if ($storage === CustomFieldStorage::Multi) {
            $rows = $record->getRelationValue('customFieldMultiValues');
            $stored = [];

            foreach ($rows instanceof Collection ? $rows : [] as $row) {
                if ($row instanceof CustomFieldMultiValue && $row->field_id === $field->id) {
                    $stored[] = $row->value;
                }
            }

            return $type->fromStorage($stored, $field);
        }

        $rows = $record->getRelationValue('customFieldValues');
        $stored = null;

        foreach ($rows instanceof Collection ? $rows : [] as $row) {
            if ($row instanceof CustomFieldValue && $row->field_id === $field->id) {
                $stored = $row->storedValue($storage);
            }
        }

        return $type->fromStorage($stored, $field);
    }

    /**
     * The ids of the entity's records with a value that starts with the text
     * in a text field marked searchable (`config.searchable`, DES-0007 K12),
     * as an `id` column for `FullTextSearch`; null when no field is, or the
     * text is empty.
     */
    public function searchableIds(string $entity, string $text): ?QueryBuilder
    {
        $fieldIds = [];

        foreach ($this->customFields->definitions($entity) as $field) {
            if ($field->type === TextType::KEY && (bool) $field->configValue(TextType::SEARCHABLE)) {
                $fieldIds[] = $field->id;
            }
        }

        $text = trim($text);

        if ($fieldIds === [] || $text === '') {
            return null;
        }

        $rows = CustomFieldValue::query()->toBase()->select('entity_id as id')->whereIn('field_id', $fieldIds);
        $this->like($this->escapeLike($text).'%')($rows);

        return $rows;
    }

    /**
     * The different texts or option values these records have in a field, in
     * the order of the database.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $records  A query of a model that uses `HasCustomFields`
     * @return list<string>
     *
     * @throws InvalidArgumentException when the field is unknown or archived, or holds no single text
     */
    public function texts(Builder $records, string $key, int $limit): array
    {
        $model = $records->getModel();
        $field = $this->resolveField($model, $key);

        if ($field->fieldType()->storage() !== CustomFieldStorage::String) {
            throw new InvalidArgumentException("Custom field [{$field->entity}.{$key}] holds no text.");
        }

        return array_values(CustomFieldValue::query()
            ->select('value_string')
            ->where('field_id', $field->id)
            ->whereNotNull('value_string')
            ->whereIn('entity_id', $records->select($model->getQualifiedKeyName()))
            ->distinct()
            ->orderBy('value_string')
            ->limit($limit)
            ->get()
            ->map(fn (CustomFieldValue $value): string => (string) $value->value_string)
            ->all());
    }

    /**
     * The entity's active field with this key.
     *
     * @throws InvalidArgumentException
     */
    private function resolveField(Model $model, string $key): CustomField
    {
        if (! in_array(HasCustomFields::class, class_uses_recursive($model), true)) {
            throw new InvalidArgumentException('['.$model::class.'] does not use '.HasCustomFields::class.'.');
        }

        $entity = $model->getMorphClass();
        $field = $this->customFields->field($entity, $key);

        if ($field === null) {
            throw new InvalidArgumentException("[{$entity}] has no custom field [{$key}].");
        }

        if ($field->isArchived()) {
            throw new InvalidArgumentException("Custom field [{$entity}.{$key}] is archived and cannot filter or sort.");
        }

        return $field;
    }

    /**
     * The correlated subquery of the record's value rows of one field
     * (`custom_field_values`, or `custom_field_multi_values` for `Multi`), aliased `cff`.
     *
     * @return Closure(QueryBuilder): void
     */
    private function valueRows(Model $model, CustomField $field): Closure
    {
        $table = $field->fieldType()->storage() === CustomFieldStorage::Multi
            ? (new CustomFieldMultiValue)->getTable()
            : (new CustomFieldValue)->getTable();

        return function (QueryBuilder $rows) use ($table, $model, $field): void {
            $rows->selectRaw('1')
                ->from($table.' as cff')
                ->where('cff.field_id', $field->id)
                ->whereColumn('cff.entity_id', $model->getQualifiedKeyName());
        };
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function filterMulti(Builder $query, CustomField $field, FilterOperator $operator, mixed $value): Builder
    {
        $values = $this->stringList($field, $value);
        $model = $query->getModel();

        $having = fn (Closure $match): Closure => function (QueryBuilder $rows) use ($model, $field, $match): void {
            $this->valueRows($model, $field)($rows);
            $match($rows);
        };

        return match ($operator) {
            FilterOperator::HasAnyOf => $query->whereExists($having($this->optionIn('cff.value', $values))),
            FilterOperator::HasNoneOf => $query->whereNotExists($having($this->optionIn('cff.value', $values))),
            FilterOperator::HasAllOf => $query->where(function (Builder $all) use ($having, $values): void {
                foreach ($values as $option) {
                    $all->whereExists($having($this->optionIn('cff.value', [$option])));
                }
            }),
            default => throw $this->unsupported($field, $operator),
        };
    }

    /**
     * @return Closure(QueryBuilder): mixed
     */
    private function stringCondition(CustomField $field, FilterOperator $operator, mixed $value): Closure
    {
        $exact = $field->fieldType()->usesOptions();

        return match ($operator) {
            FilterOperator::Equals, FilterOperator::NotEquals => $exact
                ? $this->optionIn('cff.value_string', [$this->string($field, $value)])
                : $this->like($this->escapeLike($this->string($field, $value))),
            FilterOperator::Contains => $this->like('%'.$this->escapeLike($this->string($field, $value)).'%'),
            FilterOperator::StartsWith => $this->like($this->escapeLike($this->string($field, $value)).'%'),
            FilterOperator::IsAnyOf => $this->optionIn('cff.value_string', $this->stringList($field, $value)),
            default => throw $this->unsupported($field, $operator),
        };
    }

    /**
     * Rows with one of the option values, compared exactly. The columns have
     * the default collation of MySQL and MariaDB, which ignores case and
     * accents; the plain condition still finds the rows through the index, and
     * the binary one drops the inexact matches.
     *
     * @param  literal-string  $column
     * @param  list<string>  $options
     * @return Closure(QueryBuilder): mixed
     */
    private function optionIn(string $column, array $options): Closure
    {
        return function (QueryBuilder $rows) use ($column, $options): void {
            $rows->whereIn($column, $options);

            if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $rows->whereIn(DB::raw($column.' collate utf8mb4_bin'), $options);
            }
        };
    }

    /**
     * Number comparisons cast the bound value to the column's type, so
     * MySQL compares exact decimals instead of doubles.
     *
     * @return Closure(QueryBuilder): mixed
     */
    private function numberCondition(CustomField $field, FilterOperator $operator, mixed $value): Closure
    {
        if ($operator === FilterOperator::Between) {
            $bounds = $this->pair($field, $value, fn (mixed $bound): string => $this->number($field, $bound));

            return fn (QueryBuilder $rows) => $rows->whereRaw('value_number BETWEEN CAST(? AS DECIMAL(20, 6)) AND CAST(? AS DECIMAL(20, 6))', $bounds);
        }

        $condition = match ($operator) {
            FilterOperator::Equals, FilterOperator::NotEquals => 'value_number = CAST(? AS DECIMAL(20, 6))',
            FilterOperator::LessThan => 'value_number < CAST(? AS DECIMAL(20, 6))',
            FilterOperator::LessThanOrEqual => 'value_number <= CAST(? AS DECIMAL(20, 6))',
            FilterOperator::GreaterThan => 'value_number > CAST(? AS DECIMAL(20, 6))',
            FilterOperator::GreaterThanOrEqual => 'value_number >= CAST(? AS DECIMAL(20, 6))',
            default => throw $this->unsupported($field, $operator),
        };

        $number = $this->number($field, $value);

        return fn (QueryBuilder $rows) => $rows->whereRaw($condition, [$number]);
    }

    /**
     * Dates are stored and compared as `Y-m-d` strings (DES-0005 "Dates").
     *
     * @return Closure(QueryBuilder): mixed
     */
    private function dateCondition(CustomField $field, string $column, FilterOperator $operator, mixed $value): Closure
    {
        $today = CarbonImmutable::now($this->settings->get(RegionalSettings::class)->timezone)->startOfDay();

        [$comparison, $date] = match ($operator) {
            FilterOperator::On => ['=', $this->date($field, $value)],
            FilterOperator::Before => ['<', $this->date($field, $value)],
            FilterOperator::After => ['>', $this->date($field, $value)],
            FilterOperator::Today => ['=', $today->format(DateType::FORMAT)],
            FilterOperator::Between, FilterOperator::LastDays, FilterOperator::NextDays => [null, null],
            default => throw $this->unsupported($field, $operator),
        };

        if ($comparison !== null) {
            return fn (QueryBuilder $rows) => $rows->where($column, $comparison, $date);
        }

        [$from, $to] = match ($operator) {
            FilterOperator::Between => $this->pair($field, $value, fn (mixed $bound): string => $this->date($field, $bound)),
            FilterOperator::LastDays => [$today->subDays($this->days($field, $value) - 1)->format(DateType::FORMAT), $today->format(DateType::FORMAT)],
            default => [$today->format(DateType::FORMAT), $today->addDays($this->days($field, $value) - 1)->format(DateType::FORMAT)],
        };

        return fn (QueryBuilder $rows) => $rows->where($column, '>=', $from)->where($column, '<=', $to);
    }

    /**
     * @return Closure(QueryBuilder): mixed
     */
    private function booleanCondition(CustomField $field, string $column, FilterOperator $operator): Closure
    {
        return match ($operator) {
            FilterOperator::IsTrue => fn (QueryBuilder $rows) => $rows->where($column, true),
            FilterOperator::IsFalse => fn (QueryBuilder $rows) => $rows->where($column, false),
            default => throw $this->unsupported($field, $operator),
        };
    }

    /**
     * @return Closure(QueryBuilder): mixed
     */
    private function like(string $pattern): Closure
    {
        return fn (QueryBuilder $rows) => $rows->whereRaw("value_string like ? escape '!'", [$pattern]);
    }

    private function escapeLike(string $value): string
    {
        return str_replace(
            [self::LIKE_ESCAPE, '%', '_'],
            [self::LIKE_ESCAPE.self::LIKE_ESCAPE, self::LIKE_ESCAPE.'%', self::LIKE_ESCAPE.'_'],
            $value,
        );
    }

    /**
     * @throws InvalidArgumentException
     */
    private function string(CustomField $field, mixed $value): string
    {
        if (! is_string($value) || trim($value) === '' || mb_strlen($value) > 255) {
            throw $this->invalidValue($field, 'a non-empty string of at most 255 characters');
        }

        return trim($value);
    }

    /**
     * @return list<string>
     *
     * @throws InvalidArgumentException
     */
    private function stringList(CustomField $field, mixed $value): array
    {
        if (! is_array($value) || $value === [] || count($value) > self::MAX_VALUES) {
            throw $this->invalidValue($field, 'a list of 1 to '.self::MAX_VALUES.' values');
        }

        return array_values(array_unique(array_map(fn (mixed $item): string => $this->string($field, $item), $value)));
    }

    /**
     * @throws InvalidArgumentException
     */
    private function number(CustomField $field, mixed $value): string
    {
        if (! is_int($value) && ! (is_string($value) && is_numeric(trim($value)) && ! str_contains(strtolower($value), 'e'))) {
            throw $this->invalidValue($field, 'an integer or a numeric string');
        }

        $number = NumberType::canonical((string) $value);

        if (preg_match('/^-?\d{1,14}(?:\.\d{1,6})?$/', $number) !== 1) {
            throw $this->invalidValue($field, 'an integer or a numeric string with at most 14 integer digits and 6 decimals');
        }

        return $number;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function date(CustomField $field, mixed $value): string
    {
        if (! is_string($value) || ! DateType::isDate(trim($value))) {
            throw $this->invalidValue($field, 'a `Y-m-d` date');
        }

        return trim($value);
    }

    /**
     * @throws InvalidArgumentException
     */
    private function days(CustomField $field, mixed $value): int
    {
        $days = is_string($value) && ctype_digit($value) ? (int) $value : $value;

        if (! is_int($days) || $days < 1 || $days > self::MAX_DAYS) {
            throw $this->invalidValue($field, 'a whole number of days from 1 to '.self::MAX_DAYS);
        }

        return $days;
    }

    /**
     * A `[from, to]` pair, each bound converted by `$bound`.
     *
     * @param  callable(mixed): string  $bound
     * @return array{string, string}
     *
     * @throws InvalidArgumentException
     */
    private function pair(CustomField $field, mixed $value, callable $bound): array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) !== 2) {
            throw $this->invalidValue($field, 'a [from, to] pair');
        }

        return [$bound($value[0]), $bound($value[1])];
    }

    private function invalidValue(CustomField $field, string $expected): InvalidArgumentException
    {
        return new InvalidArgumentException("The filter value of custom field [{$field->entity}.{$field->key}] must be {$expected}.");
    }

    private function unsupported(CustomField $field, FilterOperator $operator): InvalidArgumentException
    {
        return new InvalidArgumentException("Custom field [{$field->entity}.{$field->key}] with storage [{$field->fieldType()->storage()->value}] cannot apply the [{$operator->value}] operator.");
    }
}
