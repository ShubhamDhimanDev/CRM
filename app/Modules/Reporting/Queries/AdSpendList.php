<?php

namespace App\Modules\Reporting\Queries;

use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Lists\ListColumn;
use App\Modules\Platform\Data\Lists\ListDefinition;
use App\Modules\Platform\Data\Lists\ListFilter;
use App\Modules\Platform\Data\Lists\ListFilters;
use App\Modules\Platform\Data\Lists\ListSort;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\ListFieldType;
use App\Modules\Reporting\Models\AdSpend;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The `reporting.ad_spend` list (DES-0024 "Ad spend"), the latest days first.
 */
class AdSpendList
{
    public const string KEY = 'reporting.ad_spend';

    public function __construct(private readonly Settings $settings) {}

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            key: self::KEY,
            model: AdSpend::class,
            viewPermission: AdSpend::VIEW_PERMISSION,
            columns: [
                ListColumn::attribute('first_day', __('First day'), ListFieldType::Date),
                ListColumn::attribute('last_day', __('Last day'), ListFieldType::Date),
                new ListColumn(
                    key: 'channel',
                    label: __('Channel'),
                    type: ListFieldType::Select,
                    value: fn (Model $spend): ?array => $spend instanceof AdSpend ? [['label' => $this->channels()->label($spend->channel)]] : null,
                    sort: ListColumn::plainSort('channel'),
                ),
                ListColumn::attribute('campaign', __('Campaign'), nullable: true),
                ListColumn::attribute('amount', __('Amount'), ListFieldType::Money),
                ListColumn::attribute('note', __('Note'), sortable: false),
                ListColumn::relation('added_by', __('Added by'), ListFieldType::Text, 'creator'),
                ListColumn::attribute('created_at', __('Added'), ListFieldType::Date),
            ],
            filters: [
                ListFilters::day('first_day', __('First day'), 'first_day'),
                ListFilters::day('last_day', __('Last day'), 'last_day'),
                $this->channelFilter(),
                ListFilters::text('campaign', __('Campaign'), 'campaign', [FilterOperator::Contains, FilterOperator::Equals, FilterOperator::Empty, FilterOperator::NotEmpty]),
                ListFilters::money('amount', __('Amount'), 'amount'),
            ],
            defaultColumns: ['first_day', 'last_day', 'channel', 'campaign', 'amount', 'note'],
            defaultSort: new ListSort('first_day', 'desc'),
            exportPermission: AdSpend::VIEW_PERMISSION,
        );
    }

    /**
     * Read when it is used, as the channels can change.
     */
    private function channelFilter(): ListFilter
    {
        return new ListFilter(
            key: 'channel',
            label: __('Channel'),
            type: ListFieldType::Select,
            operators: [FilterOperator::IsAnyOf],
            apply: function (Builder $query, FilterOperator $operator, string|array|null $value): Builder {
                $keys = (array) $value;

                if ($keys === [] || array_any($keys, fn (string $key): bool => ! $this->channels()->has($key))) {
                    throw new InvalidArgumentException('Choose channels from the list.');
                }

                return $query->whereIn($query->qualifyColumn('channel'), $keys);
            },
            options: fn (array $active): array => $this->channels()->options(),
        );
    }

    private function channels(): LeadChannelsSettings
    {
        return $this->settings->get(LeadChannelsSettings::class);
    }
}
