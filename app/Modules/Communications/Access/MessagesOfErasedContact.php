<?php

namespace App\Modules\Communications\Access;

use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\BouncedAddress;
use App\Modules\Communications\Models\ConsentRecord;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Contacts\Contracts\ContactErasureParticipant;
use App\Modules\Contacts\Data\ErasedRecords;
use App\Modules\Contacts\Data\RecordLink;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Data\RecordIds;

/**
 * Empties the messages the CRM sent to an erased contact (DES-0013). Channel,
 * template, state and time stay, and so does the key that keeps an automatic
 * message from being sent twice. That the contact unsubscribed stays as well,
 * with the hash of the address only, so nobody writes to them again (DES-0025).
 * A consent to marketing emails holds the address, so it goes (DES-0033), and
 * so does the note that emails to it came back (DES-0039).
 */
class MessagesOfErasedContact implements ContactErasureParticipant
{
    public function label(): string
    {
        return __('Messages');
    }

    public function count(Contact $contact): int
    {
        return CustomerMessage::query()->where('contact_id', $contact->id)->count();
    }

    public function refusals(Contact $contact): array
    {
        $isSending = CustomerMessage::query()->where('contact_id', $contact->id)->where('status', MessageStatus::Queued)->exists();

        return $isSending ? [new RecordLink(__('A message to this contact is being sent. Try again in a few minutes.'))] : [];
    }

    public function kept(Contact $contact): array
    {
        return [];
    }

    public function erase(Contact $contact): ErasedRecords
    {
        $ids = CustomerMessage::query()->where('contact_id', $contact->id)->get(['id'])->map(fn (CustomerMessage $message): int => $message->id)->values()->all();
        $body = (new CustomerMessage)->forceFill(['body' => ''])->getAttributes()['body'];

        BouncedAddress::query()->whereIn('customer_message_id', CustomerMessage::query()->where('contact_id', $contact->id)->select('id'))->delete();

        foreach (array_chunk($ids, RecordIds::CHUNK) as $chunk) {
            CustomerMessage::query()->whereKey($chunk)->toBase()->update([
                'body' => $body,
                ...array_fill_keys(['to_address', 'subject', 'html', 'attachments', 'provider_message_id', 'error', 'link_token'], null),
                'updated_at' => now(),
            ]);
        }

        ConsentRecord::query()->where('contact_id', $contact->id)->delete();

        return new ErasedRecords(erased: (new RecordIds)->add(CustomerMessage::ALIAS, $ids));
    }
}
