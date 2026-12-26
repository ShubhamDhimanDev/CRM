<?php

namespace App\Modules\Contacts\Actions;

use App\Models\User;
use App\Modules\Contacts\Contracts\ContactDeletionGuards;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Soft-deletes a contact (DES-0007 "Contacts"), unless a registered
 * `ContactDeletionGuard` refuses (for example Pipelines, while the contact
 * has deals); the refusal is a validation error keyed `contact`.
 * `RecordsAudit` records `contacts.contact.deleted`. The caller authorises
 * `contacts.contact.delete` on the contact.
 */
class DeleteContact
{
    public function __construct(
        private readonly ContactDeletionGuards $guards,
        private readonly EnsureContactNotErased $ensureNotErased,
    ) {}

    /**
     * @throws ValidationException keyed `contact`
     */
    public function handle(?User $actor, Contact $contact): void
    {
        DB::transaction(function () use ($contact): void {
            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->id);
            $this->ensureNotErased->handle($contact->id);

            foreach ($this->guards->all() as $guard) {
                $refusal = $guard->refusal($contact);

                if ($refusal !== null) {
                    throw ValidationException::withMessages(['contact' => $refusal]);
                }
            }

            $contact->delete();
        });
    }
}
