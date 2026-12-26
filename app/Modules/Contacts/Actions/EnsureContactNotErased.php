<?php

namespace App\Modules\Contacts\Actions;

use App\Modules\Contacts\Models\Contact;
use Illuminate\Validation\ValidationException;

/**
 * Refuses to add something to a contact whose personal data was erased
 * (DES-0013 E6). Call it in the transaction that adds it: it locks the contact
 * for reading, so that erasing waits, or was finished before.
 */
class EnsureContactNotErased
{
    /**
     * @param  string  $field  The key of the error
     *
     * @throws ValidationException
     */
    public function handle(?int $contactId, string $field = 'contact'): void
    {
        if ($contactId === null) {
            return;
        }

        $contact = Contact::withTrashed()->sharedLock()->find($contactId, ['id', 'erased_at']);

        if ($contact?->erased_at !== null) {
            throw ValidationException::withMessages([$field => __('The personal data of this contact was erased. Nothing can be added any more.')]);
        }
    }
}
