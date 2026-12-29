<?php

namespace App\Modules\Reporting\Queries;

use App\Models\User;
use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Reporting\Models\AdSpend;

/**
 * What the ad spend form offers.
 */
class AdSpendChoices
{
    /**
     * How many of the latest leads are looked through for campaigns.
     */
    private const int LEADS_READ = 2_000;

    private const int CAMPAIGNS_MAX = 200;

    public function __construct(
        private readonly Settings $settings,
        private readonly Reports $reports,
    ) {}

    /**
     * @return list<array{value: string, label: string}>
     */
    public function channels(): array
    {
        return $this->settings->get(LeadChannelsSettings::class)->options();
    }

    /**
     * Campaigns as recent leads name them, because spend is matched with
     * leads by that name. Only for somebody who sees every lead.
     *
     * @return list<string>
     */
    public function campaigns(User $user): array
    {
        if (! $this->reports->showsAdSpend($user)) {
            return [];
        }

        $names = [];
        $latest = LeadAttribution::query()
            ->where(fn ($either) => $either->whereNotNull('campaign_name')->orWhereNotNull('utm_campaign'))
            ->latest('id')->limit(self::LEADS_READ)->toBase()->get(['campaign_name', 'utm_campaign']);

        foreach ($latest as $lead) {
            $name = trim((string) ($lead->campaign_name ?: $lead->utm_campaign));
            $names[AdSpend::campaignKey($name)] ??= $name;
        }

        unset($names['']);
        $names = array_slice(array_values($names), 0, self::CAMPAIGNS_MAX);
        natcasesort($names);

        return array_values($names);
    }
}
