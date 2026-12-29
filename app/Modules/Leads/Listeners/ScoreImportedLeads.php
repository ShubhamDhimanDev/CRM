<?php

namespace App\Modules\Leads\Listeners;

use App\Modules\Leads\Actions\LeadImporter;
use App\Modules\Leads\Jobs\RefreshLeadScores;
use App\Modules\Platform\Events\ImportFinished;
use App\Modules\Platform\Models\ImportRun;

/**
 * Scores the deals of an import once it ended, also when it failed or was
 * cancelled halfway (DES-0021 "Scoring").
 */
class ScoreImportedLeads
{
    public function handle(ImportFinished $event): void
    {
        $run = ImportRun::query()->find($event->importRunId);

        if ($run !== null && $run->importer === LeadImporter::KEY && $run->created_count > 0) {
            RefreshLeadScores::dispatch();
        }
    }
}
