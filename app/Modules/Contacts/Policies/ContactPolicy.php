<?php

namespace App\Modules\Contacts\Policies;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\RecordVisibility;

/**
 * Record checks for contacts (ADR-0009, DES-0007 "Authorization &
 * tenancy"): the scoped permission at the user's scope through
 * `RecordVisibility`. Viewing is also allowed through an access contributor
 * (K5); updating and deleting are not. Platform's gate answers the active
 * Owner and switched-off modules first.
 */
class ContactPolicy
{
    public function __construct(private readonly RecordVisibility $visibility) {}

    public function view(User $user, Contact $contact): bool
    {
        return $contact->isViewableBy($user);
    }

    public function update(User $user, Contact $contact): bool
    {
        return $this->visibility->allows($user, 'contacts.contact.update', $contact);
    }

    public function delete(User $user, Contact $contact): bool
    {
        return $this->visibility->allows($user, 'contacts.contact.delete', $contact);
    }

    /**
     * Erasing the personal data for good (DES-0013 E3); viewing through a deal
     * is enough, because the right to erase is given on its own.
     */
    public function erase(User $user, Contact $contact): bool
    {
        return $user->can('contacts.contact.erase') && $this->view($user, $contact);
    }

    /**
     * Asked for both contacts of a merge.
     */
    public function merge(User $user, Contact $contact): bool
    {
        return $user->can('contacts.contact.merge') && $this->update($user, $contact);
    }
}
