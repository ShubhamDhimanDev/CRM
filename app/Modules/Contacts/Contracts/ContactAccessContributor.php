<?php

namespace App\Modules\Contacts\Contracts;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lets another module show a contact to a user who cannot see it through
 * `contacts.contact.view` but can see a related record (DES-0007 K5): for
 * example Pipelines, when the user can see one of the contact's deals.
 * Registered with `ContactAccessContributors`; it widens viewing only,
 * never editing or deleting.
 */
interface ContactAccessContributor
{
    /**
     * Adds the condition "visible through this module" to a contacts query,
     * as one `where` group; `Contact::visibleTo()` ORs it with the
     * own/team/all rule.
     *
     * @param  Builder<covariant Contact>  $query
     */
    public function constrain(Builder $query, User $user): void;

    /**
     * Whether the user can see this contact through this module.
     */
    public function allows(User $user, Contact $contact): bool;
}
