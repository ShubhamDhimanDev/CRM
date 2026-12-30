<?php

namespace App\Modules\Activities\Access;

use App\Models\User;
use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Activities\Data\TimelineEntryType;
use App\Modules\Activities\Models\Activity;
use App\Modules\Activities\Models\PhoneCall;
use App\Modules\Contacts\Contracts\ContactMergeParticipant;
use App\Modules\Contacts\Models\Contact;

/**
 * Gives the timeline of a merged contact to the survivor and adds the
 * `contacts.merged` entry (DES-0007 "Duplicates and merge"). Notes and calls
 * written on the contact itself also name it as their record, which decides
 * who may change them, so that moves too.
 */
class TimelineOfMergedContact implements ContactMergeParticipant
{
    public function __construct(private readonly RecordTimelineEntry $recordTimelineEntry) {}

    public function label(): string
    {
        return __('Timeline entries');
    }

    public function count(Contact $contact): int
    {
        return Activity::query()->where('contact_id', $contact->id)->count();
    }

    public function move(Contact $merged, Contact $survivor, ?User $actor): void
    {
        foreach (['subject', 'context'] as $record) {
            Activity::withTrashed()
                ->where("{$record}_type", Contact::ALIAS)
                ->where("{$record}_id", $merged->id)
                ->toBase()
                ->update(["{$record}_id" => $survivor->id]);
        }

        Activity::withTrashed()->where('contact_id', $merged->id)->toBase()->update(['contact_id' => $survivor->id]);

        PhoneCall::query()->where('context_type', Contact::ALIAS)->where('context_id', $merged->id)->update(['context_id' => $survivor->id]);
        PhoneCall::query()->where('contact_id', $merged->id)->update(['contact_id' => $survivor->id]);

        $this->recordTimelineEntry->handle(new TimelineEntry(
            type: TimelineEntryType::CONTACTS_MERGED,
            subject: $survivor,
            summary: __('Merged with :contact', ['contact' => $merged->display_name]),
            contactId: $survivor->id,
            actor: $actor,
            properties: ['merged_contact_id' => $merged->id],
        ));
    }
}
