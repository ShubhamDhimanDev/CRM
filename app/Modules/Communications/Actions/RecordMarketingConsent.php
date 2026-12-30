<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\ConsentSource;
use App\Modules\Communications\Models\ConsentRecord;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Enums\ActorType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Notes that a customer agreed to marketing emails (DES-0033) or to marketing
 * SMS (DES-0034), which is what lets campaigns write to them.
 *
 * Nothing is noted for somebody who unsubscribed: anybody can type an address
 * in a form, and an old file may not know of it. A user first switches the
 * follow-up emails on again. Doing it twice keeps the first. The caller
 * authorises a user to change the contact.
 */
class RecordMarketingConsent
{
    /**
     * Timeline entry type.
     */
    public const string AGREED = 'communications.marketing_agreed';

    public function __construct(
        private readonly MarketingConsent $consent,
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  string|null  $wording  What the customer agreed to, or how the user learned of it
     * @param  string|null  $address  The address, or number in E.164 form, they gave with it; null for the one of the contact
     * @return bool Whether something was noted
     */
    public function handle(Contact $contact, ConsentSource $source, ?string $wording = null, ?User $actor = null, ?string $address = null, ChannelType $channel = ChannelType::Email): bool
    {
        return DB::transaction(function () use ($contact, $source, $wording, $actor, $address, $channel): bool {
            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->id);
            $address = mb_strtolower(trim($address ?? (string) $contact->getAttribute(MarketingConsent::contactColumnFor($channel))));

            if ($address === '' || $contact->isErased() || ! $this->consent->allowsAddress($contact->id, $address) || $this->consent->given($contact->id, $address, $channel) !== null) {
                return false;
            }

            $wording = trim((string) $wording);
            $consent = ConsentRecord::query()->create([
                'contact_id' => $contact->id,
                ConsentRecord::columnFor($channel) => $address,
                'source' => $source,
                'wording' => $wording === '' ? null : mb_substr($wording, 0, ConsentRecord::WORDING_MAX),
                'created_by' => $actor?->id,
                'given_at' => CarbonImmutable::now(),
            ]);

            $this->recordTimelineEntry->handle(new TimelineEntry(
                type: self::AGREED,
                subject: $consent,
                summary: __($channel === ChannelType::Email ? 'Agreed to marketing emails (:source)' : 'Agreed to marketing SMS (:source)', ['source' => mb_strtolower(__($source->label()))]),
                contactId: $contact->id,
                actor: $actor,
                body: $consent->wording,
            ));

            $this->recordAudit->handle(new AuditEntry(
                event: 'communications.contact.marketing_agreed',
                subject: $contact,
                actorType: $source === ConsentSource::Form ? ActorType::Customer : ActorType::User,
                actorId: $actor?->id,
                context: ['channel' => $channel->value],
            ));

            return true;
        });
    }
}
