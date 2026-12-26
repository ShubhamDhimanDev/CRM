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
 * agent owns. Viewing only. The contact ids come from the user's deals, read
 * once: looking for a deal of every contact took seconds with 24,000 contacts
 * (DES-0007 "Performance", TASK-0142).
 */
class ContactsThroughDeals implements ContactAccessContributor
{
    public function constrain(Builder $query, User $user): void
    {
        $query->whereIn(
            $query->qualifyColumn('id'),
            Deal::query()->visibleTo($user, Deal::VIEW_PERMISSION)->select('deals.contact_id'),
        );
    }

    public function allows(User $user, Contact $contact): bool
    {
        return Deal::query()->visibleTo($user, Deal::VIEW_PERMISSION)->where('contact_id', $contact->id)->exists();
    }
}
