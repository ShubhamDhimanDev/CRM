<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Data\AttributionData;
use App\Modules\Leads\Data\ChannelConditions;
use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Leads\Models\ChannelRule;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Platform\Contracts\Settings;

/**
 * The marketing channel of a lead (DES-0007 K10): the first active rule that
 * matches, in order. A source with a default channel
 * (`options.default_channel`) gives it to leads that say nothing about how
 * they arrived. A lead no rule matches is `other`.
 */
class DeriveChannel
{
    public function __construct(private readonly Settings $settings) {}

    public function handle(LeadSource $source, AttributionData $attribution): string
    {
        $default = $source->options['default_channel'] ?? null;

        if (is_string($default) && ! $attribution->hasSignals() && $this->settings->get(LeadChannelsSettings::class)->has($default)) {
            return $default;
        }

        $rules = ChannelRule::query()->where('is_active', true)->orderBy('position')->orderBy('id')->get();

        foreach ($rules as $rule) {
            if (ChannelConditions::fromArray($rule->conditions)->matches($attribution, $source->type)) {
                return $rule->channel;
            }
        }

        return LeadChannelsSettings::OTHER;
    }
}
