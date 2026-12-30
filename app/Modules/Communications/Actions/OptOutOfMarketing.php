<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MarketingOptOut;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Enums\ActorType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Stops the follow-up emails and SMS to a customer (DES-0025, #55): asked for by the
 * customer with the link in an email or STOP in an SMS, or by a user for them. Emails about
 * their quotes, invoices and jobs still go out. A consent to marketing messages
 * ends too. Doing it twice changes
 * nothing. The caller authorises a user to change the contact.
 */
class OptOutOfMarketing
{
    /**
     * Timeline entry type.
     */
    public const string UNSUBSCRIBED = 'communications.unsubscribed';

    public function __construct(
        private readonly MarketingConsent $consent,
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * With the link in an email: for its contact and the address it went to.
     */
    public function throughMessage(CustomerMessage $message): void
    {
        $this->handle($message->contact, $message->to_address, null, $message);
    }

    /**
     * With an SMS that says STOP: for the contact and the number it came from.
     */
    public function byText(Contact $contact, string $phone): void
    {
        $this->handle($contact, $phone, null, null);
    }

    public function byUser(User $actor, Contact $contact): void
    {
        $this->handle($contact, $contact->email, $actor, null);
    }

    private function handle(Contact $contact, ?string $address, ?User $actor, ?CustomerMessage $message): void
    {
        DB::transaction(function () use ($contact, $address, $actor, $message): void {
            // Two clicks at once wait here, so the second finds the first.
            Contact::query()->withTrashed()->lockForUpdate()->findOrFail($contact->id);

            if (! $this->consent->allowsAddress($contact->id, $address)) {
                return;
            }

            $optOut = MarketingOptOut::query()->create([
                'contact_id' => $contact->id,
                'address_hash' => MarketingOptOut::hashOf($address),
                'customer_message_id' => $message?->id,
                'created_by' => $actor?->id,
            ]);

            // Agreeing again takes a new consent (DES-0033).
            $this->consent->givenBy($contact->id, $address)->update(['withdrawn_at' => CarbonImmutable::now()]);

            $this->recordTimelineEntry->handle(new TimelineEntry(
                type: self::UNSUBSCRIBED,
                subject: $optOut,
                summary: $actor === null
                    ? __('The customer unsubscribed from follow-up messages')
                    : __('Follow-up messages switched off'),
                context: $message?->context,
                contactId: $contact->id,
                actor: $actor,
            ));

            $this->recordAudit->handle(new AuditEntry(
                event: 'communications.contact.unsubscribed',
                subject: $contact,
                actorType: $actor === null ? ActorType::Customer : ActorType::User,
                actorId: $actor?->id,
            ));
        });
    }
}
