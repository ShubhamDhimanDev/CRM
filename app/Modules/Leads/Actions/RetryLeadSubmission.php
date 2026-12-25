<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Enums\RejectionReason;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Jobs\ProcessLeadSubmission;
use App\Modules\Leads\Models\LeadSubmission;
use Illuminate\Support\Facades\DB;

/**
 * Processes a failed or still waiting submission again (DES-0007 K8), for
 * example after its field map or the pipeline was corrected. A lead refused
 * because its source was off is taken in once the source is on. The caller
 * authorises.
 */
class RetryLeadSubmission
{
    /**
     * @return bool False when the submission was already handled or rejected
     */
    public function handle(LeadSubmission $submission): bool
    {
        return DB::transaction(function () use ($submission): bool {
            $submission = LeadSubmission::query()->lockForUpdate()->findOrFail($submission->id);

            $isRetryable = in_array($submission->status, [SubmissionStatus::Failed, SubmissionStatus::Pending], true)
                || ($submission->rejection === RejectionReason::SourceInactive->value && $submission->source->acceptsSubmissions());

            if (! $isRetryable) {
                return false;
            }

            $submission->update(['status' => SubmissionStatus::Pending, 'rejection' => null, 'processed_at' => null]);
            ProcessLeadSubmission::dispatch($submission->id);

            return true;
        });
    }
}
