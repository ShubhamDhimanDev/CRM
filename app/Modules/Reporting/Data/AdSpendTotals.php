<?php

namespace App\Modules\Reporting\Data;

use App\Modules\Platform\Data\Money;
use App\Modules\Reporting\Enums\Breakdown;

/**
 * What was spent on ads in a period, by channel and campaign.
 */
final readonly class AdSpendTotals
{
    /**
     * @param  list<array{channel: string, campaign: string|null, campaignKey: string, amount: Money}>  $parts
     */
    public function __construct(private array $parts = []) {}

    /**
     * The spend by the key a report groups its deals by, with '' for spend
     * on no campaign. Nothing for a split that spend does not have: one
     * website form takes the leads of every channel, so there is no telling
     * what a source cost.
     *
     * @return array<array-key, array{name: string, amount: Money}>
     */
    public function by(Breakdown $by): array
    {
        $totals = [];

        foreach ($by->hasAdSpend() ? $this->parts : [] as $part) {
            if ($part['amount']->isZero()) {
                continue;
            }

            [$key, $name] = $by === Breakdown::Channel ? [$part['channel'], $part['channel']] : [$part['campaignKey'], (string) $part['campaign']];
            $totals[$key] = ['name' => $totals[$key]['name'] ?? $name, 'amount' => $part['amount']->plus($totals[$key]['amount'] ?? Money::zero())];
        }

        return $totals;
    }
}
