<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Communications\Models\MarketingOptOut;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;

/**
 * Lets a customer who asked for it get follow-up emails again (DES-0025).
 * Emails skipped meanwhile are not sent later. The caller authorises changing
 * the contact.
 */
class AllowMarketing
{
    /**
     * Timeline entry type.
     */
    public const string SUBSCRIBED = 'communications.subscribed';

    public function __construct(
        private readonly MarketingConsent $consent,
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly RecordAudit $recordAudit,
    ) {}

    public function handle(User $actor, Contact $contact): void
    {
        DB::transaction(function () use ($actor, $contact): void {
            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->id);

            if ($this->consent->optOutsOf($contact)->get()->each(fn (MarketingOptOut $optOut) => $optOut->delete())->isEmpty()) {
                return;
            }

            $this->recordTimelineEntry->handle(new TimelineEntry(
                type: self::SUBSCRIBED,
                subject: $contact,
                summary: __('Follow-up messages switched on again'),
                contactId: $contact->id,
                actor: $actor,
            ));

            $this->recordAudit->handle(new AuditEntry(event: 'communications.contact.subscribed', subject: $contact, actorId: $actor->id));
        });
    }
}
