<?php

namespace App\Modules\Pipelines\Access;

use App\Modules\Contacts\Contracts\ContactErasureParticipant;
use App\Modules\Contacts\Data\ErasedRecords;
use App\Modules\Contacts\Data\RecordLink;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Data\Settings\PipelineLabelsSettings;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Actions\EraseRecordExtras;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\RecordIds;

/**
 * Takes the person out of their deals (DES-0013): title, note on why it was
 * lost and custom fields. Stage, value, dates and owner stay, so reports do
 * not change.
 */
class DealsOfErasedContact implements ContactErasureParticipant
{
    public function __construct(
        private readonly Settings $settings,
        private readonly EraseRecordExtras $eraseExtras,
    ) {}

    public function label(): string
    {
        return $this->settings->get(PipelineLabelsSettings::class)->plural;
    }

    public function count(Contact $contact): int
    {
        return Deal::withTrashed()->where('contact_id', $contact->id)->count();
    }

    public function refusals(Contact $contact): array
    {
        return array_values(Deal::query()
            ->where('contact_id', $contact->id)
            ->where('status', DealStatus::Open)
            ->orderBy('id')
            ->get()
            ->map(fn (Deal $deal): RecordLink => new RecordLink(
                __('A :deal is still open. Mark it as won or lost.', ['deal' => $this->singular()]),
                $deal,
                $deal->title,
                route('deals.show', $deal, absolute: false),
            ))
            ->all());
    }

    public function kept(Contact $contact): array
    {
        return [];
    }

    public function erase(Contact $contact): ErasedRecords
    {
        $ids = array_values(Deal::withTrashed()->where('contact_id', $contact->id)->get(['id'])->map(fn (Deal $deal): int => $deal->id)->all());

        foreach ($ids as $id) {
            Deal::withTrashed()->whereKey($id)->toBase()->update([
                'title' => __('Erased :deal :id', ['deal' => $this->singular(), 'id' => $id]),
                'lost_note' => null,
                'updated_at' => now(),
            ]);
        }

        $this->eraseExtras->handle(Deal::ALIAS, $ids);

        return new ErasedRecords(erased: (new RecordIds)->add(Deal::ALIAS, $ids));
    }

    /**
     * What this install calls a deal.
     */
    private function singular(): string
    {
        return mb_strtolower($this->settings->get(PipelineLabelsSettings::class)->singular);
    }
}
