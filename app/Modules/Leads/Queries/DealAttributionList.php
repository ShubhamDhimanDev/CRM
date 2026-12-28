<?php

namespace App\Modules\Leads\Queries;

use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Leads\LeadsModule;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\ServiceArea;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Lists\ListColumn;
use App\Modules\Platform\Data\Lists\ListContribution;
use App\Modules\Platform\Data\Lists\ListFilter;
use App\Modules\Platform\Data\Lists\ListFilters;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\ListFieldType;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * What Leads adds to the `pipelines.deals` list (DES-0007 "Lists, record
 * types and exports", #6, #9): columns and filters on how a deal arrived.
 * They read the deal's `leadAttribution` relation, which the Leads provider
 * adds because Pipelines does not know Leads.
 */
class DealAttributionList
{
    public const string RELATION = 'leadAttribution';

    public function __construct(private readonly Settings $settings) {}

    public function contribution(): ListContribution
    {
        $text = [
            'leads.utm_source' => [__('UTM source'), 'utm_source'],
            'leads.utm_medium' => [__('UTM medium'), 'utm_medium'],
            'leads.utm_campaign' => [__('UTM campaign'), 'utm_campaign'],
            'leads.campaign' => [__('Ad campaign'), 'campaign_name'],
            'leads.adset' => [__('Ad set'), 'adset_name'],
            'leads.ad' => [__('Ad'), 'ad_name'],
            'leads.form' => [__('Form'), 'form_name'],
        ];
        $textColumns = [];
        $textFilters = [];

        foreach ($text as $key => [$label, $column]) {
            $textColumns[] = $this->column($key, $label, ListFieldType::Text, fn (LeadAttribution $attribution): mixed => $attribution->getAttribute($column));
            $textFilters[] = $this->onAttribution(ListFilters::text($key, $label, $column, [
                FilterOperator::Contains,
                FilterOperator::StartsWith,
                FilterOperator::Equals,
                FilterOperator::Empty,
                FilterOperator::NotEmpty,
            ]));
        }

        return new ListContribution(
            module: LeadsModule::key(),
            columns: [
                $this->column('leads.source', __('Source'), ListFieldType::Select, fn (LeadAttribution $attribution): array => [['label' => $attribution->source->name]], 'source'),
                $this->column('leads.channel', __('Channel'), ListFieldType::Select, fn (LeadAttribution $attribution): array => [['label' => $this->channels()->label($attribution->channel)]]),
                ...$textColumns,
                $this->column('leads.service_area', __('Service area'), ListFieldType::Select, fn (LeadAttribution $attribution): ?array => $attribution->serviceArea === null ? null : [['label' => $attribution->serviceArea->name]], 'serviceArea'),
                $this->column('leads.out_of_area', __('Out of area'), ListFieldType::Boolean, fn (LeadAttribution $attribution): bool => $attribution->out_of_area),
                $this->column('leads.incomplete', __('Form not finished'), ListFieldType::Boolean, fn (LeadAttribution $attribution): bool => $attribution->is_incomplete),
                $this->column('leads.escalated', __('Not contacted in time'), ListFieldType::Boolean, fn (LeadAttribution $attribution): bool => $attribution->escalated_at !== null),
            ],
            filters: [
                $this->onAttribution(ListFilters::ids('leads.source', __('Source'), ListFieldType::Select, 'source_id', $this->sourceOptions(...), nullable: false)),
                $this->channelFilter(),
                ...$textFilters,
                $this->onAttribution(ListFilters::ids('leads.service_area', __('Service area'), ListFieldType::Select, 'service_area_id', $this->areaOptions(...))),
                $this->flagFilter('leads.out_of_area', __('Out of area'), fn (Builder $query): Builder => $query->where($query->qualifyColumn('out_of_area'), true)),
                $this->flagFilter('leads.incomplete', __('Form not finished'), fn (Builder $query): Builder => $query->where($query->qualifyColumn('is_incomplete'), true)),
                $this->flagFilter('leads.escalated', __('Not contacted in time'), fn (Builder $query): Builder => $query->whereNotNull($query->qualifyColumn('escalated_at'))),
            ],
        );
    }

    /**
     * @param  Closure(LeadAttribution): mixed  $value
     */
    private function column(string $key, string $label, ListFieldType $type, Closure $value, ?string $with = null): ListColumn
    {
        return new ListColumn(
            key: $key,
            label: $label,
            type: $type,
            value: function (Model $deal) use ($value): mixed {
                $attribution = $deal->getRelationValue(self::RELATION);

                return $attribution instanceof LeadAttribution ? $value($attribution) : null;
            },
            with: [$with === null ? self::RELATION : self::RELATION.'.'.$with],
        );
    }

    /**
     * A filter on an attribution column, applied to the deals. "Is empty"
     * includes the deals without attribution.
     */
    private function onAttribution(ListFilter $filter): ListFilter
    {
        return new ListFilter(
            key: $filter->key,
            label: $filter->label,
            type: $filter->type,
            operators: $filter->operators,
            apply: fn (Builder $deals, FilterOperator $operator, string|array|null $value): Builder => $operator === FilterOperator::Empty
                ? $deals->whereDoesntHave(self::RELATION, fn (Builder $query): mixed => ($filter->apply)($query, FilterOperator::NotEmpty, null))
                : $deals->whereHas(self::RELATION, fn (Builder $query): mixed => ($filter->apply)($query, $operator, $value)),
            options: $filter->options,
        );
    }

    /**
     * The channels are a setting, so they are read when the filter is shown.
     */
    private function channelFilter(): ListFilter
    {
        return $this->onAttribution(new ListFilter(
            key: 'leads.channel',
            label: __('Channel'),
            type: ListFieldType::Select,
            operators: [FilterOperator::IsAnyOf],
            apply: function (Builder $query, FilterOperator $operator, string|array|null $value): Builder {
                if ((array) $value === []) {
                    throw new InvalidArgumentException('Choose values from the list.');
                }

                return $query->whereIn($query->qualifyColumn('channel'), (array) $value);
            },
            options: function (array $active): array {
                $channels = $this->channels();
                $keys = array_unique([...array_column($channels->channels, 'key'), ...$active]);

                return array_values(array_map(fn (string $key): array => ['value' => $key, 'label' => $channels->label($key)], $keys));
            },
        ));
    }

    /**
     * @param  Closure(Builder<Model>): Builder<Model>  $isSet
     */
    private function flagFilter(string $key, string $label, Closure $isSet): ListFilter
    {
        return new ListFilter(
            key: $key,
            label: $label,
            type: ListFieldType::Boolean,
            operators: [FilterOperator::IsTrue, FilterOperator::IsFalse],
            apply: fn (Builder $deals, FilterOperator $operator): Builder => $operator === FilterOperator::IsTrue
                ? $deals->whereHas(self::RELATION, $isSet)
                : $deals->whereDoesntHave(self::RELATION, $isSet),
        );
    }

    private function channels(): LeadChannelsSettings
    {
        return $this->settings->get(LeadChannelsSettings::class);
    }

    /**
     * The sources in use, and any archived one the filter names.
     *
     * @param  list<string>  $active
     * @return list<array{value: string, label: string}>
     */
    private function sourceOptions(array $active): array
    {
        $sources = LeadSource::query()->whereNull('archived_at')->orWhereIn('id', $this->ids($active))->orderBy('name')->get(['id', 'name']);
        $options = [];

        foreach ($sources as $source) {
            $options[] = ['value' => (string) $source->id, 'label' => $source->name];
        }

        return $options;
    }

    /**
     * The areas in use, and any archived one the filter names.
     *
     * @param  list<string>  $active
     * @return list<array{value: string, label: string}>
     */
    private function areaOptions(array $active): array
    {
        $areas = ServiceArea::query()->whereNull('archived_at')->orWhereIn('id', $this->ids($active))->orderBy('name')->get(['id', 'name']);
        $options = [];

        foreach ($areas as $area) {
            $options[] = ['value' => (string) $area->id, 'label' => $area->name];
        }

        return $options;
    }

    /**
     * @param  list<string>  $values
     * @return list<int>
     */
    private function ids(array $values): array
    {
        return array_map(intval(...), array_values(array_filter($values, ctype_digit(...))));
    }
}
