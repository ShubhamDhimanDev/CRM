<?php

namespace App\Modules\Portal\Queries;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Queries\ContactMatches;
use App\Modules\Portal\Data\PortalCustomer;

/**
 * The customer of an email address. Asked again on every page, so that a
 * contact whose address was changed, or who was deleted, merged or erased,
 * is out at once.
 */
class FindPortalCustomer
{
    public function __construct(private readonly ContactMatches $contacts) {}

    public function handle(string $email): ?PortalCustomer
    {
        $contacts = $this->contacts->allByEmail($email);
        $ids = array_values($contacts->map(fn (Contact $contact): int => $contact->id)->all());

        return $ids === [] ? null : new PortalCustomer(
            mb_strtolower(trim($email)),
            $ids,
            $contacts->count() === 1 ? $contacts->first()?->display_name : null,
        );
    }
}
