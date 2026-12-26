<?php

namespace App\Modules\Platform\Data\Lists;

use App\Models\User;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\ListFieldType;
use App\Modules\Platform\Models\Team;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Ready-made filters on a list model's own columns (DES-0005 "Filters"),
 * shared by the module lists: text, a fixed set of options, user and team
 * ids, and dates in the install timezone. Each refuses a value it cannot
 * use with `InvalidArgumentException`, which `ListQuery` turns into a
 * validation error.
 */
final class ListFilters
{
    /**
     * The widest `last_days` window, as for custom fields.
     */
    public const int MAX_DAYS = 3660;

    /**
     * Text with `LIKE` and escaped wildcards (`!` as the escape character):
     * case-insensitive on MySQL's default collation, ASCII case-insensitive
     * on SQLite, as custom field text filters.
     *
     * @param  literal-string  $column  A column of the list's own table, written in code
     * @param  list<FilterOperator>  $operators  Of equals, contains, starts with, empty and not empty
     */
    public static function text(string $key, string $label, string $column, array $operators): ListFilter
    {
        return new ListFilter(
            key: $key,
            label: $label,
            type: ListFieldType::Text,
            operators: $operators,
            apply: function (Builder $query, FilterOperator $operator, string|array|null $value) use ($column): Builder {
                $qualified = $query->qualifyColumn($column);
                $like = $column." like ? escape '!'";
                $text = is_string($value) ? str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value) : '';

                return match ($operator) {
                    FilterOperator::Empty => $query->where(fn (Builder $empty): Builder => $empty->whereNull($qualified)->orWhere($qualified, '')),
                    FilterOperator::NotEmpty => $query->whereNotNull($qualified)->where($qualified, '!=', ''),
                    FilterOperator::Equals => $query->whereRaw($like, [$text]),
                    FilterOperator::StartsWith => $query->whereRaw($like, [$text.'%']),
                    FilterOperator::Contains => $query->whereRaw($like, ['%'.$text.'%']),
                    default => throw new InvalidArgumentException("The [{$operator->value}] operator does not apply to text."),
                };
            },
        );
    }

    /**
     * One or more of a fixed set of values stored in the column, such as a
     * status or a priority.
     *
     * @param  list<array{value: string, label: string}>  $options
     */
    public static function options(string $key, string $label, string $column, array $options): ListFilter
    {
        $allowed = array_column($options, 'value');

        return new ListFilter(
            key: $key,
            label: $label,
            type: ListFieldType::Select,
            operators: [FilterOperator::IsAnyOf],
            apply: function (Builder $query, FilterOperator $operator, string|array|null $value) use ($column, $allowed): Builder {
                $values = (array) $value;

                if ($values === [] || array_diff($values, $allowed) !== []) {
                    throw new InvalidArgumentException('Choose values from the list.');
                }

                return $query->whereIn($query->qualifyColumn($column), $values);
            },
            options: $options,
        );
    }

    /**
     * An amount in a `decimal(19, 4)` column, as a plain decimal such as
     * `12.50`; `between` includes both amounts.
     *
     * @param  literal-string  $column
     */
    public static function money(string $key, string $label, string $column, bool $nullable = false, ?string $permission = null): ListFilter
    {
        $amount = function (mixed $value): string {
            if (! is_string($value) || preg_match('/^-?\d{1,15}(\.\d{1,4})?$/D', $value) !== 1) {
                throw new InvalidArgumentException('An amount filter needs a plain decimal.');
            }

            return $value;
        };

        return new ListFilter(
            key: $key,
            label: $label,
            type: ListFieldType::Money,
            operators: [
                FilterOperator::GreaterThanOrEqual,
                FilterOperator::LessThanOrEqual,
                FilterOperator::Between,
                ...($nullable ? [FilterOperator::Empty, FilterOperator::NotEmpty] : []),
            ],
            apply: function (Builder $query, FilterOperator $operator, string|array|null $value) use ($column, $amount): Builder {
                $qualified = $query->qualifyColumn($column);

                return match ($operator) {
                    FilterOperator::GreaterThanOrEqual => $query->where($qualified, '>=', $amount($value)),
                    FilterOperator::LessThanOrEqual => $query->where($qualified, '<=', $amount($value)),
                    FilterOperator::Between => $query->whereBetween($qualified, [$amount(((array) $value)[0] ?? null), $amount(((array) $value)[1] ?? null)]),
                    FilterOperator::Empty => $query->whereNull($qualified),
                    FilterOperator::NotEmpty => $query->whereNotNull($qualified),
                    default => throw new InvalidArgumentException("The [{$operator->value}] operator does not apply to amounts."),
                };
            },
            permission: $permission,
        );
    }

    /**
     * Records with any of the given ids in a foreign key column, or with none.
     *
     * @param  list<array{value: string, label: string}>|Closure(list<string>): list<array{value: string, label: string}>|null  $options
     */
    public static function ids(string $key, string $label, ListFieldType $type, string $column, array|Closure|null $options, bool $nullable = true): ListFilter
    {
        return new ListFilter(
            key: $key,
            label: $label,
            type: $type,
            operators: $nullable ? [FilterOperator::IsAnyOf, FilterOperator::Empty, FilterOperator::NotEmpty] : [FilterOperator::IsAnyOf],
            apply: function (Builder $query, FilterOperator $operator, string|array|null $value) use ($column): Builder {
                $qualified = $query->qualifyColumn($column);

                if ($operator === FilterOperator::Empty) {
                    return $query->whereNull($qualified);
                }

                if ($operator === FilterOperator::NotEmpty) {
                    return $query->whereNotNull($qualified);
                }

                $ids = [];

                foreach ((array) $value as $id) {
                    if (! ctype_digit($id)) {
                        throw new InvalidArgumentException('An id filter needs a list of ids.');
                    }

                    $ids[] = (int) $id;
                }

                if ($ids === []) {
                    throw new InvalidArgumentException('An id filter needs a list of ids.');
                }

                return $query->whereIn($qualified, $ids);
            },
            options: $options,
        );
    }

    /**
     * The owner (a user id column); options are the users the filter names.
     */
    public static function owner(string $key = 'owner', string $column = 'owner_id', ?string $label = null): ListFilter
    {
        return self::ids($key, $label ?? __('Owner'), ListFieldType::User, $column, fn (array $ids): array => self::userOptions($ids));
    }

    /**
     * The team (a team id column); options are the active teams.
     */
    public static function team(string $key = 'team', string $column = 'team_id', ?string $label = null): ListFilter
    {
        return self::ids($key, $label ?? __('Team'), ListFieldType::Team, $column, fn (array $ids): array => self::teamOptions());
    }

    /**
     * A timestamp column by its date in the install timezone: today, the
     * last N days, on, before, after or between dates (`Y-m-d`).
     */
    public static function date(string $key, string $label, string $column): ListFilter
    {
        return new ListFilter(
            key: $key,
            label: $label,
            type: ListFieldType::Date,
            operators: [FilterOperator::Today, FilterOperator::LastDays, FilterOperator::On, FilterOperator::Before, FilterOperator::After, FilterOperator::Between],
            apply: fn (Builder $query, FilterOperator $operator, string|array|null $value): Builder => self::applyDate($query, $column, $operator, $value),
        );
    }

    /**
     * A yes-or-no column that is never NULL.
     */
    public static function boolean(string $key, string $label, string $column): ListFilter
    {
        return new ListFilter(
            key: $key,
            label: $label,
            type: ListFieldType::Boolean,
            operators: [FilterOperator::IsTrue, FilterOperator::IsFalse],
            apply: fn (Builder $query, FilterOperator $operator): Builder => $query->where($query->qualifyColumn($column), $operator === FilterOperator::IsTrue),
        );
    }

    /**
     * Yes when a nullable column has a value, no when it is NULL.
     */
    public static function filled(string $key, string $label, string $column): ListFilter
    {
        return new ListFilter(
            key: $key,
            label: $label,
            type: ListFieldType::Boolean,
            operators: [FilterOperator::IsTrue, FilterOperator::IsFalse],
            apply: fn (Builder $query, FilterOperator $operator): Builder => $query->whereNull($query->qualifyColumn($column), not: $operator === FilterOperator::IsTrue),
        );
    }

    /**
     * A column that holds a day without a time, such as the day an invoice is
     * due.
     */
    public static function day(string $key, string $label, string $column): ListFilter
    {
        return new ListFilter(
            key: $key,
            label: $label,
            type: ListFieldType::Date,
            operators: [FilterOperator::Today, FilterOperator::LastDays, FilterOperator::NextDays, FilterOperator::On, FilterOperator::Before, FilterOperator::After, FilterOperator::Between],
            apply: function (Builder $query, FilterOperator $operator, string|array|null $value) use ($column): Builder {
                [$from, $until] = self::dayRange($operator, $value);
                $qualified = $query->qualifyColumn($column);

                if ($from !== null) {
                    $query->where($qualified, '>=', $from->toDateString());
                }

                if ($until !== null) {
                    $query->where($qualified, '<', $until->toDateString());
                }

                return $query;
            },
        );
    }

    /**
     * @param  Builder<Model>  $query
     * @param  string|list<string>|null  $value
     * @return Builder<Model>
     */
    private static function applyDate(Builder $query, string $column, FilterOperator $operator, string|array|null $value): Builder
    {
        [$from, $until] = self::dayRange($operator, $value);
        $qualified = $query->qualifyColumn($column);

        if ($from !== null) {
            $query->where($qualified, '>=', $from->utc());
        }

        if ($until !== null) {
            $query->where($qualified, '<', $until->utc());
        }

        return $query;
    }

    /**
     * The days an operator means, in the install's timezone: from the start of
     * the first to the start of the day after the last. Null is open.
     *
     * @param  string|list<string>|null  $value
     * @return array{CarbonImmutable|null, CarbonImmutable|null}
     */
    private static function dayRange(FilterOperator $operator, string|array|null $value): array
    {
        $timezone = app(Settings::class)->get(RegionalSettings::class)->timezone;
        $day = function (mixed $date) use ($timezone): CarbonImmutable {
            if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
                throw new InvalidArgumentException('A date filter needs a `Y-m-d` date.');
            }

            return CarbonImmutable::createFromFormat('Y-m-d', $date, $timezone)?->startOfDay() ?? throw new InvalidArgumentException('A date filter needs a `Y-m-d` date.');
        };
        $today = CarbonImmutable::now($timezone)->startOfDay();

        return match ($operator) {
            FilterOperator::Today => [$today, $today->addDay()],
            FilterOperator::LastDays => [$today->subDays(self::days($value) - 1), $today->addDay()],
            FilterOperator::NextDays => [$today, $today->addDays(self::days($value))],
            FilterOperator::On => [$day($value), $day($value)->addDay()],
            FilterOperator::Before => [null, $day($value)],
            FilterOperator::After => [$day($value)->addDay(), null],
            FilterOperator::Between => [$day(((array) $value)[0] ?? null), $day(((array) $value)[1] ?? null)->addDay()],
            default => throw new InvalidArgumentException("The [{$operator->value}] operator does not apply to dates."),
        };
    }

    /**
     * The number of days, today included.
     */
    private static function days(mixed $value): int
    {
        $days = is_string($value) && ctype_digit($value) ? (int) $value : 0;

        if ($days < 1 || $days > self::MAX_DAYS) {
            throw new InvalidArgumentException('This filter needs 1 to '.self::MAX_DAYS.' days.');
        }

        return $days;
    }

    /**
     * The users the active filter names.
     *
     * @param  list<string>  $ids
     * @return list<array{value: string, label: string}>
     */
    private static function userOptions(array $ids): array
    {
        $options = [];
        $users = User::query()->whereIn('id', array_map(intval(...), array_values(array_filter($ids, ctype_digit(...)))))->orderBy('name')->get(['id', 'name']);

        foreach ($users as $user) {
            $options[] = ['value' => (string) $user->id, 'label' => $user->name];
        }

        return $options;
    }

    /**
     * Every active team, by name.
     *
     * @return list<array{value: string, label: string}>
     */
    private static function teamOptions(): array
    {
        $options = [];

        foreach (Team::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'name']) as $team) {
            $options[] = ['value' => (string) $team->id, 'label' => $team->name];
        }

        return $options;
    }
}
