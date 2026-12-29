<?php

namespace App\Modules\Leads\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A lead came in (DES-0007 "Domain events"), dispatched after commit: it
 * created the deal, or was added to an open one (`isNewDeal` false, K9).
 *
 * `isImported` is for deciding what to queue. A queued listener or job reads
 * the source of the submission instead: the event it holds may be from before
 * a deploy.
 */
final readonly class LeadCaptured
{
    use Dispatchable;

    public function __construct(
        public int $dealId,
        public int $submissionId,
        public bool $isNewDeal,
        public bool $isImported = false,
    ) {}
}
