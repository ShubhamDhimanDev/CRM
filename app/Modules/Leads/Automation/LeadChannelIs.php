<?php

namespace App\Modules\Leads\Automation;

use App\Modules\Automation\Contracts\Condition;
use App\Modules\Leads\LeadsModule;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "the lead came through one of these channels" (DES-0008
 * "Conditions"), with the channel keys of `leads.channels`.
 */
class LeadChannelIs implements Condition
{
    public function key(): string
    {
        return 'leads.channel_is';
    }

    public function label(): string
    {
        return __('The lead came through a certain channel');
    }

    public function module(): string
    {
        return LeadsModule::key();
    }

    public function paramRules(): array
    {
        return [
            'channels' => ['required', 'array', 'list', 'max:50'],
            'channels.*' => ['string', 'max:50'],
        ];
    }

    public function passes(Model $subject, array $params, array $context): bool
    {
        return $subject instanceof Deal
            && LeadAttribution::query()->where('deal_id', $subject->id)->whereIn('channel', $params['channels'])->exists();
    }
}
