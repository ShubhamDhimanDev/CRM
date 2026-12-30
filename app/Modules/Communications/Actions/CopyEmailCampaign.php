<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Communications\Enums\CampaignStatus;
use App\Modules\Communications\Models\EmailCampaign;

/**
 * Makes a new draft with the text and filters of another campaign (DES-0033).
 * The caller authorises `communications.campaign.send`.
 */
class CopyEmailCampaign
{
    public function handle(User $actor, EmailCampaign $campaign): EmailCampaign
    {
        return EmailCampaign::query()->create([
            'name' => mb_substr(__('Copy of :name', ['name' => $campaign->name]), 0, SaveEmailCampaign::NAME_MAX),
            'channel' => $campaign->channel,
            'subject' => $campaign->subject,
            'body' => $campaign->body,
            'filters' => $campaign->filters,
            'status' => CampaignStatus::Draft,
            'created_by' => $actor->id,
        ]);
    }
}
