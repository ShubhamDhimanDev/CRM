<?php

namespace App\Modules\Activities\Queries;

use App\Modules\Activities\Actions\TaskSchedule;
use App\Modules\Activities\Data\Settings\TaskTypesSettings;
use App\Modules\Activities\Enums\TaskStatus;
use App\Modules\Activities\Models\Task;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Lists\ActiveFilter;
use App\Modules\Platform\Data\Lists\ListColumn;
use App\Modules\Platform\Data\Lists\ListDefinition;
use App\Modules\Platform\Data\Lists\ListFilter;
use App\Modules\Platform\Data\Lists\ListFilters;
use App\Modules\Platform\Data\Lists\ListSort;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\ListFieldType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The `activities.tasks` list (DES-0007 "Lists, record types and
 * exports"): every task the user can see, by default the open ones, soonest
 * first.
 */
class TaskList
{
    public const string KEY = 'activities.tasks';

    public function __construct(
        private readonly Settings $settings,
        private readonly TaskSchedule $schedule,
    ) {}

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            key: self::KEY,
            model: Task::class,
            viewPermission: Task::VIEW_PERMISSION,
            columns: [
                ListColumn::attribute('title', __('Title')),
                new ListColumn(
                    key: 'type',
                    label: __('Type'),
                    type: ListFieldType::Select,
                    value: fn (Model $task): ?array => $task instanceof Task ? [['label' => $this->types()->label($task->type)]] : null,
                    sort: ListColumn::plainSort('type'),
                ),
                new ListColumn(
                    key: 'status',
                    label: __('Status'),
                    type: ListFieldType::Select,
                    value: fn (Model $task): ?array => $task instanceof Task ? [['label' => __($task->status->label())]] : null,
                    sort: ListColumn::plainSort('status'),
                ),
                new ListColumn(
                    key: 'due_at',
                    label: __('Due'),
                    type: ListFieldType::Date,
                    value: fn (Model $task): ?string => $task instanceof Task ? $this->due($task) : null,
                    sort: ListColumn::nullSafeSort('due_at', ListFieldType::Date),
                ),
                ListColumn::relation('contact', __('Contact'), ListFieldType::Text, 'contact', 'display_name'),
                ListColumn::relation('owner', __('Owner'), ListFieldType::User, 'owner'),
                ListColumn::relation('team', __('Team'), ListFieldType::Team, 'team'),
                ListColumn::relation('creator', __('Created by'), ListFieldType::User, 'creator'),
                ListColumn::attribute('created_at', __('Created'), ListFieldType::Date),
                ListColumn::attribute('completed_at', __('Completed'), ListFieldType::Date, nullable: true),
            ],
            filters: [
                ListFilters::text('title', __('Title'), 'title', [FilterOperator::Contains, FilterOperator::StartsWith]),
                ListFilters::options('status', __('Status'), 'status', array_map(
                    fn (TaskStatus $status): array => ['value' => $status->value, 'label' => __($status->label())],
                    TaskStatus::cases(),
                )),
                $this->typeFilter(),
                $this->overdueFilter(),
                ListFilters::date('due_at', __('Due'), 'due_at'),
                ListFilters::owner(),
                ListFilters::team(),
                ListFilters::date('created_at', __('Created'), 'created_at'),
            ],
            defaultColumns: ['title', 'type', 'due_at', 'contact', 'owner'],
            defaultSort: new ListSort('due_at', 'asc'),
            defaultFilters: [new ActiveFilter('status', FilterOperator::IsAnyOf, [TaskStatus::Open->value])],
        );
    }

    /**
     * The types are a setting, so they are read when the filter is shown.
     */
    private function typeFilter(): ListFilter
    {
        return new ListFilter(
            key: 'type',
            label: __('Type'),
            type: ListFieldType::Select,
            operators: [FilterOperator::IsAnyOf],
            apply: fn (Builder $query, FilterOperator $operator, string|array|null $value): Builder => $query->whereIn($query->qualifyColumn('type'), (array) $value),
            options: fn (array $active): array => array_map(
                fn (array $type): array => ['value' => $type['key'], 'label' => $type['label']],
                $this->types()->types,
            ),
        );
    }

    /**
     * Open and due before now, or everything else.
     */
    private function overdueFilter(): ListFilter
    {
        return new ListFilter(
            key: 'overdue',
            label: __('Overdue'),
            type: ListFieldType::Boolean,
            operators: [FilterOperator::IsTrue, FilterOperator::IsFalse],
            apply: function (Builder $query, FilterOperator $operator): Builder {
                $status = $query->qualifyColumn('status');
                $dueAt = $query->qualifyColumn('due_at');
                $now = CarbonImmutable::now();

                return $operator === FilterOperator::IsTrue
                    ? $query->where($status, TaskStatus::Open->value)->where($dueAt, '<', $now)
                    : $query->where(fn (Builder $query): Builder => $query
                        ->where($status, '!=', TaskStatus::Open->value)
                        ->orWhereNull($dueAt)
                        ->orWhere($dueAt, '>=', $now));
            },
        );
    }

    /**
     * The day alone for a task that is due on a day.
     */
    private function due(Task $task): ?string
    {
        if ($task->due_at === null) {
            return null;
        }

        return $task->due_has_time
            ? $task->due_at->toIso8601String()
            : $this->schedule->local($task->due_at)->format('Y-m-d');
    }

    private function types(): TaskTypesSettings
    {
        return $this->settings->get(TaskTypesSettings::class);
    }
}
