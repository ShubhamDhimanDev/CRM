<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Takes back the consent to marketing emails (DES-0033) or SMS (DES-0034), for example one that
 * was noted by mistake. Campaigns no longer write to the customer; other
 * follow-up emails go on. The caller authorises changing the contact.
 */
class WithdrawMarketingConsent
{
    /**
     * Timeline entry type.
     */
    public const string WITHDRAWN = 'communications.marketing_withdrawn';

    public function __construct(
        private readonly MarketingConsent $consent,
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly RecordAudit $recordAudit,
    ) {}

    public function handle(User $actor, Contact $contact, ChannelType $channel = ChannelType::Email): void
    {
        DB::transaction(function () use ($actor, $contact, $channel): void {
            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->id);

            if ($this->consent->givenBy($contact->id, (string) $contact->getAttribute(MarketingConsent::contactColumnFor($channel)), $channel)->update(['withdrawn_at' => CarbonImmutable::now()]) === 0) {
                return;
            }

            $this->recordTimelineEntry->handle(new TimelineEntry(
                type: self::WITHDRAWN,
                subject: $contact,
                summary: __($channel === ChannelType::Email ? 'Consent to marketing emails removed' : 'Consent to marketing SMS removed'),
                contactId: $contact->id,
                actor: $actor,
            ));

            $this->recordAudit->handle(new AuditEntry(event: 'communications.contact.marketing_withdrawn', subject: $contact, actorId: $actor->id, context: ['channel' => $channel->value]));
        });
    }
}
