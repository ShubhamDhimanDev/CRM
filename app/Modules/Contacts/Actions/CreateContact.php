<?php

namespace App\Modules\Contacts\Actions;

use App\Models\User;
use App\Modules\Contacts\Data\ContactData;
use App\Modules\Contacts\Events\ContactCreated;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a contact (DES-0007 "Contacts"). The owner defaults to the actor
 * and the team to the owner's primary team; `RecordsAudit` records
 * `contacts.contact.created` and `ContactCreated` is dispatched after
 * commit. The caller authorises `contacts.contact.create`; custom field
 * values and tags are saved by the caller with the record's update rules.
 */
class CreateContact
{
    public function __construct(private readonly ContactAttributes $attributes) {}

    /**
     * @param  User|null  $actor  The user creating it; null for capture and imports
     * @param  User|null  $owner  Null means the actor
     *
     * @throws ValidationException
     */
    public function handle(?User $actor, ContactData $data, ?User $owner = null, ?Team $team = null): Contact
    {
        $attributes = $this->attributes->validated($data);
        $owner ??= $actor;

        return DB::transaction(function () use ($actor, $attributes, $owner, $team): Contact {
            $contact = new Contact($attributes);
            $contact->owner_id = $owner?->id;
            $contact->team_id = $team->id ?? $owner?->primary_team_id;
            $contact->created_by = $actor?->id;
            $this->attributes->derive($contact);
            $contact->save();

            DB::afterCommit(fn () => ContactCreated::dispatch($contact->id));

            return $contact;
        });
    }
}
