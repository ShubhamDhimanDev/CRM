<?php

namespace App\Modules\Leads\Queries;

use App\Modules\Activities\Actions\ManualEntryRules;
use App\Modules\Activities\Enums\CallOutcome;
use App\Modules\Activities\Models\Activity;
use App\Modules\Communications\Enums\EmailDirection;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Leads\Actions\CaptureLead;
use App\Modules\Leads\Enums\LeadResponse;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Database\Eloquent\Builder;

/**
 * How customers responded, by deal (DES-0021 "Scoring", #18): an email in a
 * conversation about the deal that no machine sent, a call in which somebody
 * was reached, and another enquiry.
 */
class LeadResponses
{
    /**
     * @param  list<int>  $dealIds
     * @return array<int, list<LeadResponse>>
     */
    public function of(array $dealIds): array
    {
        $entries = fn (string $type): Builder => Activity::query()
            ->where('context_type', Deal::ALIAS)
            ->whereIn('context_id', $dealIds)
            ->where('type', $type);

        $found = [
            [LeadResponse::Email, EmailThread::query()
                ->where('context_type', Deal::ALIAS)
                ->whereIn('context_id', $dealIds)
                ->whereHas('emails', fn (Builder $emails): Builder => $emails->where('direction', EmailDirection::Inbound)->where('is_automatic', false))],
            [LeadResponse::Call, $entries(ManualEntryRules::CALL)->where('properties->outcome', CallOutcome::Connected->value)],
            [LeadResponse::Enquiry, $entries(CaptureLead::RESUBMITTED)],
        ];
        $responses = [];

        foreach ($found as [$response, $query]) {
            foreach ($query->distinct()->pluck('context_id') as $dealId) {
                $responses[(int) $dealId][] = $response;
            }
        }

        return $responses;
    }
}
