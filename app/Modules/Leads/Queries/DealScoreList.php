<?php

namespace App\Modules\Leads\Queries;

use App\Modules\Leads\Data\ScoreBand;
use App\Modules\Leads\Data\Settings\LeadScoringSettings;
use App\Modules\Leads\LeadsModule;
use App\Modules\Leads\Models\LeadScore;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Lists\ListColumn;
use App\Modules\Platform\Data\Lists\ListContribution;
use App\Modules\Platform\Data\Lists\ListFilter;
use App\Modules\Platform\Data\Lists\SortExpression;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\ListFieldType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The score and its band in the `pipelines.deals` list (DES-0021 "Scoring",
 * #18), through the deal's `leadScore` relation, which the Leads provider
 * adds. Deals without a score sort last.
 */
class DealScoreList
{
    public const string RELATION = 'leadScore';

    public function __construct(
        private readonly Settings $settings,
        private readonly ScoreForDeal $scoreForDeal,
    ) {}

    public function contribution(): ListContribution
    {
        return new ListContribution(
            module: LeadsModule::key(),
            columns: [
                new ListColumn(
                    key: 'leads.score',
                    label: __('Score'),
                    type: ListFieldType::Number,
                    value: fn (Model $deal): ?int => $this->scoreOf($deal)?->score,
                    sort: $this->sort(...),
                    with: [self::RELATION],
                ),
                new ListColumn(
                    key: 'leads.band',
                    label: __('Score band'),
                    type: ListFieldType::Select,
                    value: fn (Model $deal): ?array => ($score = $this->scoreOf($deal)) === null ? null : [['label' => $this->scoreForDeal->badge($score->band)['label']]],
                    with: [self::RELATION],
                ),
            ],
            filters: [$this->bandFilter()],
        );
    }

    private function scoreOf(Model $deal): ?LeadScore
    {
        $score = $deal->getRelationValue(self::RELATION);

        return $score instanceof LeadScore ? $score : null;
    }

    /**
     * @param  Builder<Model>  $query
     * @param  'asc'|'desc'  $direction
     * @return Builder<Model>
     */
    private function sort(Builder $query, string $direction): Builder
    {
        $score = '(select lead_scores.score from lead_scores where lead_scores.deal_id = '.$query->getQuery()->getGrammar()->wrap($query->qualifyColumn('id')).')';

        if ($query->getQuery()->columns === null) {
            $query->select($query->qualifyColumn('*'));
        }

        return $query
            ->addSelect(SortExpression::emptyFlag($score))
            ->addSelect(SortExpression::value($score, '0'))
            ->orderBy('list_sort_empty')
            ->orderBy('list_sort_value', $direction);
    }

    /**
     * The bands are a setting, so they are read when the filter is shown.
     */
    private function bandFilter(): ListFilter
    {
        return new ListFilter(
            key: 'leads.band',
            label: __('Score band'),
            type: ListFieldType::Select,
            operators: [FilterOperator::IsAnyOf],
            apply: function (Builder $deals, FilterOperator $operator, string|array|null $value): Builder {
                if ((array) $value === []) {
                    throw new InvalidArgumentException('Choose values from the list.');
                }

                return $deals->whereHas(self::RELATION, fn (Builder $query): Builder => $query->whereIn($query->qualifyColumn('band'), (array) $value));
            },
            options: function (array $active): array {
                $keys = array_map(fn (ScoreBand $band): string => $band->key, $this->settings->get(LeadScoringSettings::class)->bands);

                return array_values(array_map(
                    fn (string $key): array => ['value' => $key, 'label' => $this->scoreForDeal->badge($key)['label']],
                    array_unique([...$keys, ...$active]),
                ));
            },
        );
    }
}
