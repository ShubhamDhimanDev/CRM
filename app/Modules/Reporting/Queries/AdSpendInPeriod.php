<?php

namespace App\Modules\Reporting\Queries;

use App\Modules\Platform\Data\Money;
use App\Modules\Reporting\Data\AdSpendTotals;
use App\Modules\Reporting\Data\ReportPeriod;
use App\Modules\Reporting\Models\AdSpend;
use Carbon\CarbonImmutable;

/**
 * Adds up the ad spend of a period (DES-0024 "Ad spend"). Spend over days
 * that are only partly in the period counts for the part that is, spread
 * evenly over its days.
 */
class AdSpendInPeriod
{
    public function __construct(private readonly DealSums $sums) {}

    public function handle(ReportPeriod $period): AdSpendTotals
    {
        $within = AdSpend::query()
            ->where('first_day', '>=', $period->firstDay)
            ->where('last_day', '<=', $period->lastDay)
            ->toBase()
            ->selectRaw('channel, campaign_key, max(campaign) as campaign, sum(amount) as amount_sum')
            ->groupBy('channel', 'campaign_key')
            ->get();
        $parts = [];

        foreach ($within as $row) {
            $parts[] = ['channel' => (string) $row->channel, 'campaign' => $row->campaign, 'campaignKey' => (string) $row->campaign_key, 'amount' => $this->sums->money($row->amount_sum)];
        }

        $partly = AdSpend::query()
            ->where('first_day', '<=', $period->lastDay)
            ->where('last_day', '>=', $period->firstDay)
            ->where(fn ($outside) => $outside->where('first_day', '<', $period->firstDay)->orWhere('last_day', '>', $period->lastDay))
            ->get(['id', 'channel', 'campaign', 'campaign_key', 'first_day', 'last_day', 'amount']);

        foreach ($partly as $spend) {
            $parts[] = ['channel' => $spend->channel, 'campaign' => $spend->campaign, 'campaignKey' => $spend->campaign_key, 'amount' => $this->share($spend, $period)];
        }

        return new AdSpendTotals($parts);
    }

    private function share(AdSpend $spend, ReportPeriod $period): Money
    {
        $days = $this->days(max($spend->first_day, $period->firstDay), min($spend->last_day, $period->lastDay));

        return Money::of($spend->amount->amount->mul($days)->div($this->days($spend->first_day, $spend->last_day), Money::SCALE));
    }

    /**
     * How many days, the last one included.
     */
    private function days(string $first, string $last): int
    {
        return (int) CarbonImmutable::parse($first, 'UTC')->diffInDays(CarbonImmutable::parse($last, 'UTC')) + 1;
    }
}
