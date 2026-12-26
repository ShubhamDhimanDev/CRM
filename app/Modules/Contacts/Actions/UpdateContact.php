<?php

namespace App\Modules\Contacts\Actions;

use App\Models\User;
use App\Modules\Contacts\Data\ContactData;
use App\Modules\Contacts\Events\ContactUpdated;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Replaces a contact's details (DES-0007 "Contacts"). `RecordsAudit`
 * records the changed columns as `contacts.contact.updated` and
 * `ContactUpdated` is dispatched after commit; a save that changes nothing
 * records and dispatches nothing. The caller authorises
 * `contacts.contact.update` on the contact.
 */
class UpdateContact
{
    public function __construct(
        private readonly ContactAttributes $attributes,
        private readonly EnsureContactNotErased $ensureNotErased,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(?User $actor, Contact $contact, ContactData $data): Contact
    {
        $attributes = $this->attributes->validated($data);

        return DB::transaction(function () use ($contact, $attributes): Contact {
            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->id);
            $this->ensureNotErased->handle($contact->id);
            $contact->fill($attributes);
            $this->attributes->derive($contact);

            if ($contact->isDirty()) {
                $contact->save();
                DB::afterCommit(fn () => ContactUpdated::dispatch($contact->id));
            }

            return $contact;
        });
    }
}
