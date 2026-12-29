<?php

namespace App\Modules\Leads\Listeners;

use App\Modules\Activities\Actions\ManualEntryRules;
use App\Modules\Activities\Events\ActivityLogged;
use App\Modules\Communications\Events\InboundEmailReceived;
use App\Modules\Leads\Actions\AlertHighScore;
use App\Modules\Leads\Actions\ScoreLeads;
use App\Modules\Leads\Events\LeadCaptured;
use App\Modules\Pipelines\Events\DealReopened;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Events\CustomFieldValuesSaved;

/**
 * Scores a deal again when something its score depends on changed (DES-0021
 * "Scoring"): it came in, its fields were saved, the customer responded or it
 * was reopened. Not queued, so the page after a save shows the new score; the
 * alert itself is sent by a queue.
 *
 * New deals of an import are scored together when it ends
 * (`ScoreImportedLeads`): one at a time takes a fifth of the import's time.
 */
class UpdateLeadScore
{
    public function __construct(
        private readonly ScoreLeads $scoreLeads,
        private readonly AlertHighScore $alertHighScore,
    ) {}

    public function handle(LeadCaptured|CustomFieldValuesSaved|ActivityLogged|InboundEmailReceived|DealReopened $event): void
    {
        $dealId = match (true) {
            $event instanceof CustomFieldValuesSaved => $event->entity === Deal::ALIAS ? $event->entityId : null,
            $event instanceof ActivityLogged => $event->type === ManualEntryRules::CALL && $event->contextType === Deal::ALIAS ? $event->contextId : null,
            $event instanceof InboundEmailReceived => ! $event->isAutomatic && $event->contextType === Deal::ALIAS ? $event->contextId : null,
            $event instanceof LeadCaptured => $event->isNewDeal && $event->isImported ? null : $event->dealId,
            default => $event->dealId,
        };

        if ($dealId === null) {
            return;
        }

        foreach ($this->scoreLeads->handle(Deal::query()->whereKey($dealId)->get()) as $risenId) {
            $this->alertHighScore->handle($risenId);
        }
    }
}
