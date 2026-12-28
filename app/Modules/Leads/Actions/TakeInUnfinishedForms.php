<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Data\FormOptions;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Jobs\ProcessLeadSubmission;
use App\Modules\Leads\Models\LeadSubmission;

/**
 * Makes leads of the forms visitors left unfinished (DES-0021 "Unfinished
 * forms", #4), once nothing was heard of the visit for a while. When the form
 * no longer keeps them, the drafts are deleted instead.
 */
class TakeInUnfinishedForms
{
    /**
     * How long a visitor has to finish the form before it counts as left.
     */
    public const int WAIT_MINUTES = 30;

    /**
     * @return int How many became leads
     */
    public function handle(): int
    {
        $taken = 0;

        LeadSubmission::query()
            ->with('source')
            ->where('status', SubmissionStatus::Draft)
            ->where('received_at', '<', now()->subMinutes(self::WAIT_MINUTES))
            ->lazyById()
            ->each(function (LeadSubmission $submission) use (&$taken): void {
                // Only while it is a draft: it may be sent or taken back now.
                $draft = LeadSubmission::query()->whereKey($submission->id)->where('status', SubmissionStatus::Draft);

                if (! $submission->source->acceptsSubmissions() || ! FormOptions::of($submission->source)->keepsUnfinished) {
                    $draft->delete();

                    return;
                }

                if ($draft->update(['status' => SubmissionStatus::Pending]) === 1) {
                    ProcessLeadSubmission::dispatch($submission->id);
                    $taken++;
                }
            });

        return $taken;
    }
}
