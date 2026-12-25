<?php

namespace App\Modules\Pipelines\Access;

use App\Models\User;
use App\Modules\Contacts\Contracts\ContactMergeParticipant;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Data\Settings\PipelineLabelsSettings;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;

/**
 * Gives the deals of a merged contact to the survivor (DES-0007 "Duplicates
 * and merge"). The merge's audit entry says how many; the deals get none.
 */
class DealsOfMergedContact implements ContactMergeParticipant
{
    public function __construct(private readonly Settings $settings) {}

    public function label(): string
    {
        return $this->settings->get(PipelineLabelsSettings::class)->plural;
    }

    public function count(Contact $contact): int
    {
        return Deal::query()->where('contact_id', $contact->id)->count();
    }

    public function move(Contact $merged, Contact $survivor, ?User $actor): void
    {
        Deal::withTrashed()->where('contact_id', $merged->id)->update(['contact_id' => $survivor->id]);
    }
}
