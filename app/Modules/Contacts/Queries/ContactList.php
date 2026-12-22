<?php

namespace App\Modules\Contacts\Queries;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Lists\ListColumn;
use App\Modules\Platform\Data\Lists\ListDefinition;
use App\Modules\Platform\Data\Lists\ListFilter;
use App\Modules\Platform\Data\Lists\ListSort;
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
 * The `contacts.contacts` list (DES-0007 "Lists, record types and
 * exports"): newest first, with name, email, phone, locality, owner and
 * created columns and filters. Custom field and tag columns and filters are
 * added by the list registry; other modules may contribute more.
 */
class ContactList
{
    public const string KEY = 'contacts.contacts';

    /**
     * The widest `last_days` window, as for custom fields.
     */
    private const int MAX_DAYS = 3660;

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            key: self::KEY,
            model: Contact::class,
            viewPermission: Contact::VIEW_PERMISSION,
            columns: [
                ListColumn::attribute('display_name', __('Name')),
                ListColumn::attribute('email', __('Email'), nullable: true),
                ListColumn::attribute('phone', __('Phone'), sortable: false),
                ListColumn::attribute('locality', __('Locality'), nullable: true),
                ListColumn::attribute('postcode', __('Postcode'), sortable: false),
                new ListColumn(
                    key: 'owner',
                    label: __('Owner'),
                    type: ListFieldType::User,
                    value: fn (Model $contact): ?array => ($owner = $contact->getRelationValue('owner')) instanceof User ? [['label' => $owner->name]] : null,
                    with: ['owner'],
                ),
                new ListColumn(
                    key: 'team',
                    label: __('Team'),
                    type: ListFieldType::Team,
                    value: fn (Model $contact): ?array => ($team = $contact->getRelationValue('team')) instanceof Team ? [['label' => $team->name]] : null,
                    with: ['team'],
                ),
                ListColumn::attribute('created_at', __('Created'), ListFieldType::Date),
            ],
            filters: [
                $this->textFilter('name', __('Name'), 'display_name', [FilterOperator::Contains, FilterOperator::StartsWith]),
                $this->textFilter('email', __('Email'), 'email_normalized', [FilterOperator::Contains, FilterOperator::Empty, FilterOperator::NotEmpty]),
                $this->textFilter('phone', __('Phone'), 'phone', [FilterOperator::Contains, FilterOperator::Empty, FilterOperator::NotEmpty]),
                $this->textFilter('locality', __('Locality'), 'locality', [FilterOperator::Contains, FilterOperator::Equals, FilterOperator::Empty]),
                $this->textFilter('postcode', __('Postcode'), 'postcode', [FilterOperator::Equals, FilterOperator::StartsWith, FilterOperator::Empty]),
                new ListFilter(
                    key: 'owner',
                    label: __('Owner'),
                    type: ListFieldType::User,
                    operators: [FilterOperator::IsAnyOf, FilterOperator::Empty, FilterOperator::NotEmpty],
                    apply: $this->idFilter('owner_id'),
                    options: fn (array $ids): array => $this->userOptions($ids),
                ),
                new ListFilter(
                    key: 'team',
                    label: __('Team'),
                    type: ListFieldType::Team,
                    operators: [FilterOperator::IsAnyOf, FilterOperator::Empty, FilterOperator::NotEmpty],
                    apply: $this->idFilter('team_id'),
                    options: fn (array $ids): array => $this->teamOptions(),
                ),
                new ListFilter(
                    key: 'created_at',
                    label: __('Created'),
                    type: ListFieldType::Date,
                    operators: [FilterOperator::Today, FilterOperator::LastDays, FilterOperator::On, FilterOperator::Before, FilterOperator::After, FilterOperator::Between],
                    apply: $this->createdFilter(...),
                ),
            ],
            defaultColumns: ['display_name', 'email', 'phone', 'owner', 'created_at'],
            defaultSort: new ListSort('created_at', 'desc'),
        );
    }

    /**
     * A text filter on one column (`LIKE` with escaped wildcards; see
     * `likeClause()`).
     *
     * @param  list<FilterOperator>  $operators
     */
    private function textFilter(string $key, string $label, string $column, array $operators): ListFilter
    {
        return new ListFilter(
            key: $key,
            label: $label,
            type: ListFieldType::Text,
            operators: $operators,
            apply: function (Builder $query, FilterOperator $operator, string|array|null $value) use ($column): Builder {
                $qualified = $query->qualifyColumn($column);
                $text = is_string($value) ? str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value) : '';

                return match ($operator) {
                    FilterOperator::Empty => $query->where(fn (Builder $empty): Builder => $empty->whereNull($qualified)->orWhere($qualified, '')),
                    FilterOperator::NotEmpty => $query->whereNotNull($qualified)->where($qualified, '!=', ''),
                    FilterOperator::Equals => $query->whereRaw($this->likeClause($column), [$text]),
                    FilterOperator::StartsWith => $query->whereRaw($this->likeClause($column), [$text.'%']),
                    FilterOperator::Contains => $query->whereRaw($this->likeClause($column), ['%'.$text.'%']),
                    default => throw new InvalidArgumentException("The [{$operator->value}] operator does not apply to text."),
                };
            },
        );
    }

    /**
     * The `LIKE` condition of a text filter column, with `!` as the escape
     * character: case-insensitive on MySQL's default collation, ASCII
     * case-insensitive on SQLite (as custom field text filters).
     *
     * @return literal-string
     */
    private function likeClause(string $column): string
    {
        return match ($column) {
            'display_name' => "contacts.display_name like ? escape '!'",
            'email_normalized' => "contacts.email_normalized like ? escape '!'",
            'phone' => "contacts.phone like ? escape '!'",
            'locality' => "contacts.locality like ? escape '!'",
            'postcode' => "contacts.postcode like ? escape '!'",
            default => throw new InvalidArgumentException("[{$column}] is not a text filter column."),
        };
    }

    /**
     * A filter on a user or team id column.
     *
     * @return Closure(Builder<Model>, FilterOperator, string|list<string>|null): Builder<Model>
     */
    private function idFilter(string $column): Closure
    {
        return function (Builder $query, FilterOperator $operator, string|array|null $value) use ($column): Builder {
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

            return $query->whereIn($qualified, $ids);
        };
    }

    /**
     * The creation date in the install timezone, compared as a UTC range.
     *
     * @param  Builder<Model>  $query
     * @param  string|list<string>|null  $value
     * @return Builder<Model>
     */
    private function createdFilter(Builder $query, FilterOperator $operator, string|array|null $value): Builder
    {
        $timezone = app(Settings::class)->get(RegionalSettings::class)->timezone;
        $day = function (mixed $date) use ($timezone): CarbonImmutable {
            if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
                throw new InvalidArgumentException('A date filter needs a `Y-m-d` date.');
            }

            return CarbonImmutable::createFromFormat('Y-m-d', $date, $timezone)?->startOfDay() ?? throw new InvalidArgumentException('A date filter needs a `Y-m-d` date.');
        };
        $today = CarbonImmutable::now($timezone)->startOfDay();

        [$from, $until] = match ($operator) {
            FilterOperator::Today => [$today, $today->addDay()],
            FilterOperator::LastDays => (function () use ($value, $today): array {
                $days = is_string($value) && ctype_digit($value) ? (int) $value : 0;

                if ($days < 1 || $days > self::MAX_DAYS) {
                    throw new InvalidArgumentException('A last-days filter needs 1 to '.self::MAX_DAYS.' days.');
                }

                return [$today->subDays($days - 1), $today->addDay()];
            })(),
            FilterOperator::On => [$day($value), $day($value)->addDay()],
            FilterOperator::Before => [null, $day($value)],
            FilterOperator::After => [$day($value)->addDay(), null],
            FilterOperator::Between => [$day(((array) $value)[0] ?? null), $day(((array) $value)[1] ?? null)->addDay()],
            default => throw new InvalidArgumentException("The [{$operator->value}] operator does not apply to the creation date."),
        };

        $column = $query->qualifyColumn('created_at');

        if ($from !== null) {
            $query->where($column, '>=', $from->utc());
        }

        if ($until !== null) {
            $query->where($column, '<', $until->utc());
        }

        return $query;
    }

    /**
     * The users the active owner filter names.
     *
     * @param  list<string>  $ids
     * @return list<array{value: string, label: string}>
     */
    private function userOptions(array $ids): array
    {
        $options = [];
        $users = User::query()->whereIn('id', array_map(intval(...), array_filter($ids, ctype_digit(...))))->orderBy('name')->get(['id', 'name']);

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
    private function teamOptions(): array
    {
        $options = [];

        foreach (Team::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'name']) as $team) {
            $options[] = ['value' => (string) $team->id, 'label' => $team->name];
        }

        return $options;
    }
}
