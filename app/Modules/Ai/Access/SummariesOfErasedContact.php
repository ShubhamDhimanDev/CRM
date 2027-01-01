<?php

namespace App\Modules\Ai\Access;

use App\Modules\Ai\Models\DealSummary;
use App\Modules\Contacts\Contracts\ContactErasureParticipant;
use App\Modules\Contacts\Data\ErasedRecords;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Data\RecordIds;
use Illuminate\Database\Eloquent\Builder;

/**
 * Deletes the summaries of the deals of an erased contact (DES-0013,
 * DES-0045).
 */
class SummariesOfErasedContact implements ContactErasureParticipant
{
    public function label(): string
    {
        return __('AI summaries');
    }

    public function count(Contact $contact): int
    {
        return $this->summariesOf($contact)->count();
    }

    public function refusals(Contact $contact): array
    {
        return [];
    }

    public function kept(Contact $contact): array
    {
        return [];
    }

    public function erase(Contact $contact): ErasedRecords
    {
        $ids = array_values($this->summariesOf($contact)->get(['id'])->map(fn (DealSummary $summary): int => $summary->id)->all());

        DealSummary::query()->whereKey($ids)->delete();

        return new ErasedRecords(erased: (new RecordIds)->add(DealSummary::ALIAS, $ids));
    }

    /**
     * @return Builder<DealSummary>
     */
    private function summariesOf(Contact $contact): Builder
    {
        return DealSummary::query()->whereIn('deal_id', Deal::withTrashed()->select('id')->where('contact_id', $contact->id));
    }
}
