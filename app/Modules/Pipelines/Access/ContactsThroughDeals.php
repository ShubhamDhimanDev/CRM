<?php

namespace App\Modules\Pipelines\Access;

use App\Models\User;
use App\Modules\Contacts\Contracts\ContactAccessContributor;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Database\Eloquent\Builder;

/**
 * A user sees a contact when they can see one of its deals (DES-0007 K5):
 * the agent working a repeat customer's new deal sees the contact another
 * agent owns. Viewing only. At S1 a correlated `EXISTS` on
 * `deals (contact_id, status)`; see DES-0007 "Performance" for the S2 form.
 */
class ContactsThroughDeals implements ContactAccessContributor
{
    public function constrain(Builder $query, User $user): void
    {
        $query->whereExists(
            Deal::query()
                ->visibleTo($user, Deal::VIEW_PERMISSION)
                ->whereColumn('deals.contact_id', $query->qualifyColumn('id'))
                ->select('deals.id'),
        );
    }

    public function allows(User $user, Contact $contact): bool
    {
        return Deal::query()->visibleTo($user, Deal::VIEW_PERMISSION)->where('contact_id', $contact->id)->exists();
    }
}
