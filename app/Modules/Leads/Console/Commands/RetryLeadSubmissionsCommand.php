<?php

namespace App\Modules\Leads\Console\Commands;

use App\Modules\Leads\Actions\RetryLeadSubmission;
use App\Modules\Leads\Enums\RejectionReason;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Models\LeadSubmission;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Processes form posts again (DES-0007 K8): the failed ones after their
 * cause was corrected, and, on a schedule, those still waiting because their
 * job was lost. The job is unique per post, so one that is only slow is not
 * processed twice.
 */
#[Signature('leads:submissions:retry
    {id?* : Only these submissions}
    {--waiting : Those waiting for more than 15 minutes, instead of the failed ones}
    {--refused : Those refused because their source was off, now that it is on, instead of the failed ones}')]
#[Description('Process failed or stuck form posts again')]
class RetryLeadSubmissionsCommand extends Command
{
    public const int WAITING_MINUTES = 15;

    public function handle(RetryLeadSubmission $retryLeadSubmission): int
    {
        $ids = array_map(intval(...), (array) $this->argument('id'));
        $isWaiting = (bool) $this->option('waiting');
        $queued = 0;

        LeadSubmission::query()
            ->select('id')
            ->when(
                $this->option('refused'),
                fn (Builder $query): Builder => $query->where('rejection', RejectionReason::SourceInactive),
                fn (Builder $query): Builder => $query->where('status', $isWaiting ? SubmissionStatus::Pending : SubmissionStatus::Failed),
            )
            ->when($isWaiting, fn (Builder $query): Builder => $query->where('received_at', '<', now()->subMinutes(self::WAITING_MINUTES)))
            ->when($ids !== [], fn (Builder $query): Builder => $query->whereKey($ids))
            ->lazyById()
            ->each(function (LeadSubmission $submission) use ($retryLeadSubmission, &$queued): void {
                $queued += (int) $retryLeadSubmission->handle($submission);
            });

        $this->components->info("{$queued} form posts queued again.");

        return self::SUCCESS;
    }
}
