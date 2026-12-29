<?php

namespace App\Modules\Contacts\Queries;

use App\Modules\Contacts\Models\Contact;

/**
 * A contact with everything its page shows (TASK-0068), also for the two
 * sides of the merge page (TASK-0078). The caller authorises viewing it.
 */
class ContactDetails
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Contact $contact): array
    {
        $contact->load(['company:id,name', 'owner:id,name', 'team:id,name', 'tags']);

        return [
            'id' => $contact->id,
            'firstName' => $contact->first_name,
            'lastName' => $contact->last_name,
            'displayName' => $contact->display_name,
            'email' => $contact->email,
            'phone' => $contact->phone,
            'phoneE164' => $contact->phone_e164,
            'addressLine1' => $contact->address_line1,
            'addressLine2' => $contact->address_line2,
            'locality' => $contact->locality,
            'region' => $contact->region,
            'postcode' => $contact->postcode,
            'countryCode' => $contact->country_code,
            'company' => $contact->company === null ? null : ['id' => $contact->company->id, 'name' => $contact->company->name],
            'owner' => $contact->owner === null ? null : ['id' => $contact->owner->id, 'name' => $contact->owner->name],
            'team' => $contact->team === null ? null : ['id' => $contact->team->id, 'name' => $contact->team->name],
            'createdAt' => $contact->created_at?->toIso8601String(),
            'customFields' => $contact->customFields(),
            'tags' => $contact->tags->map(fn ($tag): array => ['id' => $tag->id, 'name' => $tag->name, 'colour' => $tag->colour])->values()->all(),
        ];
    }
}
