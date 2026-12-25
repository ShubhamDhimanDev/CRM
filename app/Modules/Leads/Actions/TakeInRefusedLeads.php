<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Enums\RejectionReason;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use Illuminate\Validation\ValidationException;

/**
 * Takes in the leads that were refused while their source was off (#8), once
 * it is on. They are queued like new ones. The caller authorises
 * `leads.source.update`.
 */
class TakeInRefusedLeads
{
    public function __construct(private readonly RetryLeadSubmission $retryLeadSubmission) {}

    /**
     * How many leads are waiting; refused leads are kept for 30 days.
     */
    public function count(LeadSource $source): int
    {
        return LeadSubmission::query()
            ->where('source_id', $source->id)
            ->where('rejection', RejectionReason::SourceInactive)
            ->count();
    }

    /**
     * @return int How many leads were queued
     *
     * @throws ValidationException keyed `source` while the source is off
     */
    public function handle(LeadSource $source): int
    {
        if (! $source->acceptsSubmissions()) {
            throw ValidationException::withMessages(['source' => __('Switch :source on first.', ['source' => $source->name])]);
        }

        $queued = 0;

        LeadSubmission::query()
            ->where('source_id', $source->id)
            ->where('rejection', RejectionReason::SourceInactive)
            ->lazyById()
            ->each(function (LeadSubmission $submission) use (&$queued): void {
                $queued += (int) $this->retryLeadSubmission->handle($submission);
            });

        return $queued;
    }
}
