<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Communications\Enums\CampaignStatus;
use App\Modules\Communications\Models\EmailCampaign;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a draft (DES-0033). A campaign that was sent stays, as the record of
 * who got what. The caller authorises `communications.campaign.send`.
 */
class DeleteEmailCampaign
{
    /**
     * @throws ValidationException keyed `campaign`
     */
    public function handle(EmailCampaign $campaign): void
    {
        DB::transaction(fn () => SaveEmailCampaign::locked($campaign, CampaignStatus::Draft)->delete());
    }
}
