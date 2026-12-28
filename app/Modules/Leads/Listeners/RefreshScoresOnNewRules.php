<?php

namespace App\Modules\Leads\Listeners;

use App\Modules\Leads\Data\Settings\LeadScoringSettings;
use App\Modules\Leads\Jobs\RefreshLeadScores;
use App\Modules\Platform\Events\SettingsUpdated;

/**
 * Scores the open deals again after the bands or rules changed (DES-0021
 * "Scoring").
 */
class RefreshScoresOnNewRules
{
    public function handle(SettingsUpdated $event): void
    {
        if ($event->group === LeadScoringSettings::group()) {
            RefreshLeadScores::dispatch();
        }
    }
}
