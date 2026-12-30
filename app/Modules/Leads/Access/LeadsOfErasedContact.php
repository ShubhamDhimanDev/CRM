<?php

namespace App\Modules\Leads\Access;

use App\Modules\Contacts\Contracts\ContactErasureParticipant;
use App\Modules\Contacts\Data\ErasedRecords;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadProduct;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Data\RecordIds;
use Illuminate\Database\Eloquent\Builder;

/**
 * Empties what an erased contact sent, and removes from where it came what
 * can point to the person (DES-0013). The number at the ad platform stays, so
 * that the same lead is not read again; so do channel, campaign and form.
 */
class LeadsOfErasedContact implements ContactErasureParticipant
{
    public function label(): string
    {
        return __('Forms and leads they sent');
    }

    public function count(Contact $contact): int
    {
        return LeadSubmission::query()->whereIn('deal_id', $this->dealsOf($contact))->count();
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
        $ids = LeadSubmission::query()
            ->whereIn('deal_id', $this->dealsOf($contact))
            ->get(['id'])
            ->map(fn (LeadSubmission $submission): int => $submission->id)
            ->values()
            ->all();

        foreach (array_chunk($ids, RecordIds::CHUNK) as $chunk) {
            LeadSubmission::query()->whereKey($chunk)->toBase()->update([
                'payload' => '[]',
                ...array_fill_keys(['rejection', 'ip_address', 'user_agent'], null),
            ]);
        }

        LeadAttribution::query()->whereIn('deal_id', $this->dealsOf($contact))->toBase()->update(
            array_fill_keys(['referrer', 'landing_page', 'click_ids', 'postcode', 'locality'], null),
        );

        // A product that is not in the catalogue is text the person sent.
        LeadProduct::query()->whereIn('deal_id', $this->dealsOf($contact))->whereNull('catalogue_item_id')->delete();

        return new ErasedRecords(erased: (new RecordIds)->add(LeadSubmission::ALIAS, $ids));
    }

    /**
     * @return Builder<Deal>
     */
    private function dealsOf(Contact $contact): Builder
    {
        return Deal::withTrashed()->select('id')->where('contact_id', $contact->id);
    }
}
