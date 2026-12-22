<?php

namespace App\Modules\Contacts\Contracts;

use App\Modules\Contacts\Models\Contact;

/**
 * Lets another module refuse to delete a contact that its records still
 * use (DES-0007 "Contacts"): for example Pipelines, while the contact has
 * deals. Registered with `ContactDeletionGuards`; `DeleteContact` asks every
 * guard first.
 */
interface ContactDeletionGuard
{
    /**
     * Why the contact cannot be deleted, or null when this module does not mind.
     */
    public function refusal(Contact $contact): ?string;
}
