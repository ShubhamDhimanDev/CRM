<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Activities\Models\Activity;
use App\Modules\Communications\Data\IncomingText;
use App\Modules\Communications\Events\TextFromStranger;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Queries\ContactMatches;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Queries\RoleHolders;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes in an SMS of a customer (DES-0034): it goes on the timeline of their
 * open deal, or of the contact, and whoever has the customer is told. STOP and
 * words like it end all marketing messages instead. Doing it twice changes
 * nothing.
 */
class ReceiveCustomerText
{
    /**
     * Timeline entry type.
     */
    public const string RECEIVED = 'communications.sms_received';

    /**
     * Notification type.
     */
    public const string NOTIFICATION = 'communications.sms_received';

    /**
     * The words phone companies read as an opt-out.
     */
    private const array STOP_WORDS = ['stop', 'stopall', 'unsubscribe', 'cancel', 'end', 'quit', 'optout', 'opt out', 'revoke'];

    public function __construct(
        private readonly ContactMatches $contacts,
        private readonly TimelineTargetRegistry $targets,
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly OptOutOfMarketing $optOut,
        private readonly NotifyUsers $notifyUsers,
        private readonly RoleHolders $roleHolders,
    ) {}

    public function handle(IncomingText $text): void
    {
        $contact = $this->contacts->byPhone($text->from);
        $isOptOut = $text->isOptOut || self::isStop($text->text);

        if ($contact === null) {
            if (! $isOptOut) {
                TextFromStranger::dispatch($text);
            }

            return;
        }

        DB::transaction(function () use ($text, $contact, $isOptOut): void {
            // Two deliveries at once wait here, so the second finds the first.
            Contact::query()->lockForUpdate()->findOrFail($contact->id);

            if ($this->isKnown($contact, $text)) {
                return;
            }

            $record = $this->targets->openRecordsOf([$contact->id])[0] ?? $contact;
            $body = trim(implode("\n", array_filter([
                $text->text,
                $text->files > 0 ? trans_choice('{1} With a file, which only the SMS service shows.|[2,*] With :count files, which only the SMS service shows.', $text->files) : '',
            ])));

            $this->recordTimelineEntry->handle(new TimelineEntry(
                type: self::RECEIVED,
                subject: $record,
                summary: __('SMS received: :text', ['text' => Str::squish($body)]),
                context: $record,
                contactId: $contact->id,
                body: $body,
                properties: ['external_id' => $text->externalId],
                occurredAt: $text->receivedAt,
            ));

            if ($isOptOut) {
                $this->optOut->byText($contact, $text->from);

                return;
            }

            $this->alert($contact, $record, $text, $body);
        });
    }

    public static function isStop(string $text): bool
    {
        return in_array(mb_strtolower(trim($text, " \n\r\t.!\"'")), self::STOP_WORDS, true);
    }

    private function isKnown(Contact $contact, IncomingText $text): bool
    {
        return Activity::withTrashed()
            ->where('contact_id', $contact->id)
            ->where('type', self::RECEIVED)
            ->where('properties->external_id', $text->externalId)
            ->exists();
    }

    /**
     * To the owner of the deal, else of the contact, else to the Owners.
     */
    private function alert(Contact $contact, Model $record, IncomingText $text, string $body): void
    {
        $target = $this->targets->forRecord($record);
        $owner = User::query()->whereNull('deactivated_at')->find($target?->ownerIdOf($record) ?? $contact->owner_id);

        $this->notifyUsers->handle(
            self::NOTIFICATION,
            $owner === null ? $this->roleHolders->activeUsersWith(DefaultRole::Owner) : [$owner],
            new NotificationData(
                title: __('SMS from :customer', ['customer' => $contact->display_name]),
                body: $body,
                url: $target?->urlOf($record),
                subject: $record,
            ),
            "text:{$text->provider}:{$text->externalId}",
        );
    }
}
