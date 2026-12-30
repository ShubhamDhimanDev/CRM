<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Communications\Enums\CampaignStatus;
use App\Modules\Communications\Models\EmailCampaign;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stops a campaign (DES-0033): one that waits for its time is a draft again,
 * one that is being sent is paused. Emails handed to the queue in the last
 * minute still go out. The caller authorises `communications.campaign.send`.
 */
class StopEmailCampaign
{
    /**
     * @throws ValidationException keyed `campaign`
     */
    public function handle(EmailCampaign $campaign): EmailCampaign
    {
        return DB::transaction(function () use ($campaign): EmailCampaign {
            $campaign = SaveEmailCampaign::locked($campaign, CampaignStatus::Scheduled, CampaignStatus::Sending);

            $campaign->update($campaign->status === CampaignStatus::Scheduled
                ? ['status' => CampaignStatus::Draft, 'scheduled_at' => null, 'sent_by' => null]
                : ['status' => CampaignStatus::Paused, 'pause_reason' => null]);

            return $campaign;
        });
    }
}
