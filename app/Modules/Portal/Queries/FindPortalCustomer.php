<?php

namespace App\Modules\Portal\Queries;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Queries\ContactMatches;
use App\Modules\Portal\Data\PortalCustomer;
use App\Modules\Portal\Models\PortalEmailHold;

/**
 * The customer of an email address. Asked again on every page, so that a
 * contact whose address was changed, or who was deleted, merged or erased,
 * is out at once. A contact whose new address waits for approval is left out
 * (DES-0031 P13).
 */
class FindPortalCustomer
{
    public function __construct(private readonly ContactMatches $contacts) {}

    public function handle(string $email): ?PortalCustomer
    {
        $contacts = $this->contacts->allByEmail($email);
        $held = PortalEmailHold::query()->whereIn('contact_id', $contacts->modelKeys())->pluck('contact_id')->all();
        $contacts = $contacts->reject(fn (Contact $contact): bool => in_array($contact->id, $held, true));
        $ids = array_values($contacts->map(fn (Contact $contact): int => $contact->id)->all());

        return $ids === [] ? null : new PortalCustomer(
            mb_strtolower(trim($email)),
            $ids,
            $contacts->count() === 1 ? $contacts->first()?->display_name : null,
        );
    }
}
