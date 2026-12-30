<?php

namespace App\Modules\Reporting\Queries;

use App\Models\User;
use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Money;
use App\Modules\Reporting\Data\AdFigures;
use App\Modules\Reporting\Data\AdSpendTotals;
use App\Modules\Reporting\Data\ReportPeriod;
use App\Modules\Reporting\Data\ReportRow;
use App\Modules\Reporting\Enums\Breakdown;
use App\Modules\Reporting\Models\AdSpend;
use Illuminate\Database\Query\Builder;
use stdClass;

/**
 * The figures of the reports, for the deals a user may see, in one query for
 * the whole and one for each split. They mean what they mean on the
 * dashboard: a lead counts on the day it came in, a won or lost deal on the
 * day it was closed, and won value is the final value of the won deals, not
 * the money received.
 */
class DealBreakdown
{
    /**
     * Forms take any campaign name from a web address, so there can be many.
     * What is left goes in one row.
     */
    public const int ROWS_MAX = 50;

    public function __construct(
        private readonly DealSums $deals,
        private readonly Settings $settings,
    ) {}

    public function total(User $user, ReportPeriod $period, string $name): ReportRow
    {
        return $this->row($name, $this->figures($user, $period)->first());
    }

    /**
     * The best first; deals without a source, owner or so on stand last.
     * Ad spend goes with the deals of the same channel or campaign, and has a
     * row of its own when there are none.
     *
     * @param  AdSpendTotals  $spent  The ad spend of the same period
     * @return list<ReportRow>
     */
    public function by(Breakdown $by, User $user, ReportPeriod $period, AdSpendTotals $spent = new AdSpendTotals): array
    {
        $found = $this->figures($user, $period)
            ->selectRaw(match ($by) {
                Breakdown::Owner => 'deals.owner_id',
                Breakdown::Source => 'lead_attributions.source_id',
                Breakdown::Channel => 'lead_attributions.channel',
                Breakdown::Campaign => "coalesce(nullif(lead_attributions.campaign_name, ''), nullif(lead_attributions.utm_campaign, ''))",
            }.' as group_key')
            ->groupBy('group_key')
            ->get();

        $names = $this->names($by, array_values($found->pluck('group_key')->filter(fn (mixed $key): bool => $key !== null)->all()));
        $rows = [];
        $nameless = null;

        foreach ($found as $figures) {
            if ($figures->group_key === null) {
                $nameless = $this->row($by->emptyLabel(), $figures);
            } else {
                $row = $this->row($names[$figures->group_key] ?? (string) $figures->group_key, $figures);
                // MySQL already takes campaigns that differ in capitals together.
                $key = $by === Breakdown::Campaign ? AdSpend::campaignKey((string) $figures->group_key) : (string) $figures->group_key;
                $rows[$key] = isset($rows[$key]) ? ReportRow::together($rows[$key]->name, [$rows[$key], $row]) : $row;
            }
        }

        foreach ($spent->by($by) as $key => ['name' => $name, 'amount' => $amount]) {
            if ($key === '') {
                // Leads without a campaign can be of any channel, so they are not what this bought.
                $nameless = ($nameless ?? $this->row($by->emptyLabel(), null))->withAds(new AdFigures($amount));
            } else {
                $row = $rows[$key] ?? $this->row($names[$key] ?? $name, null);
                $rows[$key] = $row->withAds(new AdFigures($amount, $row->leads, $row->value));
            }
        }

        usort($rows, fn (ReportRow $a, ReportRow $b): int => $b->value->compare($a->value)
            ?: [$b->won, $b->leads] <=> [$a->won, $a->leads]
            ?: ($b->ads->spend ?? Money::zero())->compare($a->ads->spend ?? Money::zero())
            ?: $a->name <=> $b->name);

        if (count($rows) > self::ROWS_MAX) {
            $rest = array_splice($rows, self::ROWS_MAX);
            $rows[] = ReportRow::together(__(':count others', ['count' => count($rest)]), $rest);
        }

        return $nameless === null ? $rows : [...$rows, $nameless];
    }

    /**
     * One pass over the deals that came in or were closed in the period.
     */
    private function figures(User $user, ReportPeriod $period): Builder
    {
        $bounds = [$period->from, $period->until];
        $cameIn = 'deals.created_at >= ? and deals.created_at < ?';
        $closed = 'deals.status = ? and deals.closed_at >= ? and deals.closed_at < ?';
        $online = array_column(SourceType::online(), 'value');
        $types = implode(', ', array_fill(0, count($online), '?'));
        // Only a customer who wrote online waits for an answer, see LeadResponse.
        $answered = "{$cameIn} and lead_sources.type in ({$types}) and deals.first_contacted_at is not null";

        return $this->deals->visibleTo($user)
            ->toBase()
            ->leftJoin('lead_attributions', 'lead_attributions.deal_id', '=', 'deals.id')
            ->leftJoin('lead_sources', 'lead_sources.id', '=', 'lead_attributions.source_id')
            ->where(fn (Builder $either): Builder => $either
                ->where(fn (Builder $new): Builder => $new
                    ->where('deals.created_at', '>=', $period->from)
                    ->where('deals.created_at', '<', $period->until))
                ->orWhere(fn (Builder $done): Builder => $done
                    ->whereIn('deals.status', [DealStatus::Won->value, DealStatus::Lost->value])
                    ->where('deals.closed_at', '>=', $period->from)
                    ->where('deals.closed_at', '<', $period->until)))
            ->selectRaw("sum(case when {$cameIn} then 1 else 0 end) as leads", $bounds)
            ->selectRaw("sum(case when {$answered} then 1 else 0 end) as answered", [...$bounds, ...$online])
            ->selectRaw("sum(case when {$answered} then ".LeadResponse::secondsSql().' else 0 end) as answer_seconds', [...$bounds, ...$online])
            ->selectRaw("sum(case when {$closed} then 1 else 0 end) as won", [DealStatus::Won->value, ...$bounds])
            ->selectRaw("sum(case when {$closed} then 1 else 0 end) as lost", [DealStatus::Lost->value, ...$bounds])
            ->selectRaw("sum(case when {$closed} then deals.value end) as value_sum", [DealStatus::Won->value, ...$bounds]);
    }

    private function row(string $name, ?stdClass $figures): ReportRow
    {
        return new ReportRow(
            $name,
            (int) ($figures->leads ?? 0),
            (int) ($figures->answered ?? 0),
            (int) ($figures->answer_seconds ?? 0),
            (int) ($figures->won ?? 0),
            (int) ($figures->lost ?? 0),
            $this->deals->money($figures?->value_sum),
        );
    }

    /**
     * What people call the groups; a campaign is its own name.
     *
     * @param  list<mixed>  $keys
     * @return array<array-key, string>
     */
    private function names(Breakdown $by, array $keys): array
    {
        return match ($by) {
            Breakdown::Owner => User::query()->whereKey($keys)->pluck('name', 'id')->all(),
            Breakdown::Source => LeadSource::query()->whereKey($keys)->pluck('name', 'id')->all(),
            Breakdown::Channel => array_column($this->settings->get(LeadChannelsSettings::class)->channels, 'label', 'key'),
            Breakdown::Campaign => [],
        };
    }
}
