<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Scheduling\Data\BookingDetails;

/**
 * Where the job of a deal most likely is: the contact's address or, while
 * that has no street, the place the lead gave (DES-0010 "create").
 */
class ServiceAddress
{
    public function of(Deal $deal): BookingDetails
    {
        $contact = $deal->contact;
        $lead = (string) $contact->address_line1 === '' ? LeadAttribution::query()->where('deal_id', $deal->id)->first(['id', 'postcode', 'locality']) : null;

        return $lead !== null && ($lead->postcode !== null || $lead->locality !== null)
            ? new BookingDetails(locality: $lead->locality, postcode: $lead->postcode)
            : new BookingDetails($contact->address_line1, $contact->address_line2, $contact->locality, $contact->postcode);
    }
}
