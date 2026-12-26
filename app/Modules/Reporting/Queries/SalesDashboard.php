<?php

namespace App\Modules\Reporting\Queries;

use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Pipelines\Data\Settings\PipelineLabelsSettings;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Reporting\Data\ReportPeriod;
use Carbon\CarbonImmutable;

/**
 * The sales figures of the dashboard (#61): new leads today, the average
 * time to the first contact, open value, won revenue this month and the
 * conversion rate. Only deals the user may see count, and days and months
 * are those of the install's timezone.
 */
class SalesDashboard
{
    public const string PERMISSION = 'reporting.dashboard.view';

    /**
     * How far back the response time and the conversion rate look.
     */
    public const int RECENT_DAYS = 30;

    public const int MONTHS = 6;

    public function __construct(
        private readonly DealSums $deals,
        private readonly LeadResponse $response,
        private readonly OpenDeals $open,
        private readonly ClosedDeals $closed,
        private readonly RecordVisibility $visibility,
        private readonly Settings $settings,
        private readonly Clock $clock,
    ) {}

    /**
     * Null for a user who may see no deals at all.
     *
     * @return array<string, mixed>|null
     */
    public function handle(User $user): ?array
    {
        if (! $this->visibility->permits($user, Deal::VIEW_PERMISSION)) {
            return null;
        }

        $today = ReportPeriod::today($this->clock);
        $recent = ReportPeriod::lastDays($this->clock, self::RECENT_DAYS);
        $thisMonth = ReportPeriod::thisMonth($this->clock);

        return [
            'labels' => $this->settings->get(PipelineLabelsSettings::class)->toArray(),
            'recentDays' => self::RECENT_DAYS,
            'newToday' => [
                'count' => $this->deals->visibleTo($user)->where('created_at', '>=', $today->from)->where('created_at', '<', $today->until)->count(),
                'url' => $this->dealsUrl(['filter' => 'created_at', 'operator' => FilterOperator::Today->value]),
            ],
            'response' => $this->response->handle($user, $recent),
            'open' => [
                ...$this->open->total($user),
                'url' => $this->dealsUrl(['filter' => 'status', 'operator' => FilterOperator::IsAnyOf->value, 'value' => [DealStatus::Open->value]]),
                'pipelines' => $this->open->byStage($user),
            ],
            'won' => [
                ...$this->closed->won($user, $thisMonth),
                'months' => $this->months($user),
                'url' => $this->dealsUrl(
                    ['filter' => 'status', 'operator' => FilterOperator::IsAnyOf->value, 'value' => [DealStatus::Won->value]],
                    ['filter' => 'closed_at', 'operator' => FilterOperator::Between->value, 'value' => [$thisMonth->firstDay, $thisMonth->lastDay]],
                ),
            ],
            'conversion' => $this->closed->conversion($user, $recent),
        ];
    }

    /**
     * What was won in each of the last months, the current one last.
     *
     * @return list<array{label: string, name: string, count: int, value: string}>
     */
    private function months(User $user): array
    {
        $locale = $this->settings->get(RegionalSettings::class)->locale;
        $months = [];

        foreach (ReportPeriod::lastMonths($this->clock, self::MONTHS) as $period) {
            $month = CarbonImmutable::parse($period->firstDay, 'UTC')->settings(['locale' => $locale]);
            $months[] = [
                'label' => $month->isoFormat('MMM'),
                'name' => $month->isoFormat('MMMM YYYY'),

                ...$this->closed->won($user, $period),
            ];
        }

        return $months;
    }

    /**
     * The deals list, showing the deals behind a figure.
     *
     * @param  array{filter: string, operator: string, value?: list<string>}  ...$filters
     */
    private function dealsUrl(array ...$filters): string
    {
        return route('deals.index', ['filters' => $filters], absolute: false);
    }
}
