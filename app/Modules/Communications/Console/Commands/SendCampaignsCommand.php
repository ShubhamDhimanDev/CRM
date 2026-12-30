<?php

namespace App\Modules\Communications\Console\Commands;

use App\Modules\Communications\Actions\SendDueCampaigns;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Every minute from the scheduler (DES-0033).
 */
#[Signature('communications:send-campaigns')]
#[Description('Send the next emails of the campaigns under way')]
class SendCampaignsCommand extends Command
{
    public function handle(SendDueCampaigns $sendDueCampaigns): int
    {
        $this->components->info("Emails handed to the queue: {$sendDueCampaigns->handle()}.");

        return self::SUCCESS;
    }
}
