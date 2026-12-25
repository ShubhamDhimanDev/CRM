<?php

namespace App\Modules\Leads\Data;

use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Pipelines\Models\Deal;

/**
 * What became of a captured lead: the deal it created, or the open deal it
 * was added to (K9).
 */
final readonly class CapturedLead
{
    public function __construct(
        public Deal $deal,
        public LeadSubmission $submission,
        public bool $isNewDeal,
    ) {}
}
