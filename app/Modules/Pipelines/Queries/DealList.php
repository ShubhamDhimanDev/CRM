<?php

namespace App\Modules\Pipelines\Queries;

use App\Modules\Pipelines\Enums\DealPriority;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Platform\Data\Lists\ActiveFilter;
use App\Modules\Platform\Data\Lists\ListColumn;
use App\Modules\Platform\Data\Lists\ListDefinition;
use App\Modules\Platform\Data\Lists\ListFilters;
use App\Modules\Platform\Data\Lists\ListSort;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\ListFieldType;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * The `pipelines.deals` list (DES-0007 "Lists, record types and exports"):
 * by default open deals, newest first. Custom field and tag columns and
 * filters are added by the list registry; Leads contributes the source and
 * attribution ones (TASK-0058).
 */
class DealList
{
    public const string KEY = 'pipelines.deals';

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            key: self::KEY,
            model: Deal::class,
            viewPermission: Deal::VIEW_PERMISSION,
            columns: [
                ListColumn::attribute('title', __('Title')),
                ListColumn::relation('contact', __('Contact'), ListFieldType::Text, 'contact', 'display_name'),
                ListColumn::relation('pipeline', __('Pipeline'), ListFieldType::Select, 'pipeline'),
                new ListColumn(
                    key: 'company',
                    label: __('Company'),
                    type: ListFieldType::Text,
                    value: fn (Model $deal): ?string => $deal instanceof Deal ? $deal->contact->company?->name : null,
                    with: ['contact.company'],
                ),
                ListColumn::relation('stage', __('Stage'), ListFieldType::Select, 'stage'),
                $this->labelColumn('status', __('Status'), fn (Deal $deal): string => $deal->status->label()),
                ListColumn::attribute('value', __('Value'), ListFieldType::Money, nullable: true),
                $this->labelColumn('priority', __('Priority'), fn (Deal $deal): string => $deal->priority->label()),
                ListColumn::relation('owner', __('Owner'), ListFieldType::User, 'owner'),
                ListColumn::relation('team', __('Team'), ListFieldType::Team, 'team'),
                ListColumn::attribute('created_at', __('Created'), ListFieldType::Date),
                ListColumn::attribute('stage_entered_at', __('In stage since'), ListFieldType::Date),
                ListColumn::attribute('last_activity_at', __('Last activity'), ListFieldType::Date, nullable: true),
                ListColumn::attribute('closed_at', __('Closed'), ListFieldType::Date, nullable: true),
            ],
            filters: [
                ListFilters::text('title', __('Title'), 'title', [FilterOperator::Contains, FilterOperator::StartsWith]),
                ListFilters::options('status', __('Status'), 'status', array_map(
                    fn (DealStatus $status): array => ['value' => $status->value, 'label' => __($status->label())],
                    DealStatus::cases(),
                )),
                ListFilters::ids('pipeline', __('Pipeline'), ListFieldType::Select, 'pipeline_id', fn (array $ids): array => $this->pipelineOptions(), nullable: false),
                ListFilters::ids('stage', __('Stage'), ListFieldType::Select, 'stage_id', fn (array $ids): array => $this->stageOptions(), nullable: false),
                ListFilters::options('priority', __('Priority'), 'priority', array_map(
                    fn (DealPriority $priority): array => ['value' => $priority->value, 'label' => __($priority->label())],
                    DealPriority::cases(),
                )),
                ListFilters::owner(),
                ListFilters::team(),
                ListFilters::date('created_at', __('Created'), 'created_at'),
                ListFilters::filled('contacted', __('Contacted'), 'first_contacted_at'),
                ListFilters::date('closed_at', __('Closed'), 'closed_at'),
            ],
            defaultColumns: ['title', 'contact', 'stage', 'value', 'owner', 'created_at'],
            defaultSort: new ListSort('created_at', 'desc'),
            defaultFilters: [new ActiveFilter('status', FilterOperator::IsAnyOf, [DealStatus::Open->value])],
            searchProvider: DealSearch::class,
            exportPermission: 'pipelines.deal.export',
        );
    }

    /**
     * A column of an enum attribute, shown by the enum's label.
     *
     * @param  Closure(Deal): string  $text
     */
    private function labelColumn(string $key, string $label, Closure $text): ListColumn
    {
        return new ListColumn(
            key: $key,
            label: $label,
            type: ListFieldType::Select,
            value: fn (Model $deal): ?array => $deal instanceof Deal ? [['label' => __($text($deal))]] : null,
            sort: ListColumn::plainSort($key),
        );
    }

    /**
     * Active pipelines in board order.
     *
     * @return list<array{value: string, label: string}>
     */
    private function pipelineOptions(): array
    {
        $options = [];

        foreach (Pipeline::query()->whereNull('archived_at')->orderBy('position')->orderBy('id')->get(['id', 'name']) as $pipeline) {
            $options[] = ['value' => (string) $pipeline->id, 'label' => $pipeline->name];
        }

        return $options;
    }

    /**
     * Active stages of active pipelines, labelled "Pipeline: Stage" when
     * there is more than one pipeline.
     *
     * @return list<array{value: string, label: string}>
     */
    private function stageOptions(): array
    {
        $stages = PipelineStage::query()
            ->join('pipelines', 'pipelines.id', '=', 'pipeline_stages.pipeline_id')
            ->whereNull('pipelines.archived_at')
            ->whereNull('pipeline_stages.archived_at')
            ->orderBy('pipelines.position')
            ->orderBy('pipelines.id')
            ->orderBy('pipeline_stages.position')
            ->orderBy('pipeline_stages.id')
            ->get(['pipeline_stages.id', 'pipeline_stages.name', 'pipeline_stages.pipeline_id', 'pipelines.name as pipeline_name']);
        $several = $stages->pluck('pipeline_id')->unique()->count() > 1;
        $options = [];

        foreach ($stages as $stage) {
            $pipelineName = $stage->getAttribute('pipeline_name');
            $options[] = [
                'value' => (string) $stage->id,
                'label' => $several && is_string($pipelineName) ? $pipelineName.': '.$stage->name : $stage->name,
            ];
        }

        return $options;
    }
}
