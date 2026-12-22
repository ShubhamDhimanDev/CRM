<?php

namespace App\Modules\Contacts\Actions;

use App\Models\User;
use App\Modules\Contacts\Contracts\PhoneNormalizer;
use App\Modules\Contacts\Data\ContactData;
use App\Modules\Contacts\Events\ContactUpdated;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The contact of an inbound lead or import row (DES-0007 "Lead capture",
 * #16): an existing contact with the same normalised email, else the same
 * E.164 phone, else a new one. An existing contact only gains the details
 * it has none of, so a repeat lead never overwrites what staff entered;
 * owner and team are not changed. Merged-away and deleted contacts are not
 * matched. Visibility is not applied: matching is install-wide (K5).
 */
class FindOrCreateContact
{
    public function __construct(
        private readonly CreateContact $createContact,
        private readonly ContactAttributes $attributes,
        private readonly PhoneNormalizer $phones,
    ) {}

    /**
     * `wasRecentlyCreated` on the result tells a new contact from a match.
     *
     * @param  User|null  $owner  The owner of a new contact
     *
     * @throws ValidationException when a new contact would identify no one
     */
    public function handle(?User $actor, ContactData $data, ?User $owner = null, ?Team $team = null): Contact
    {
        $attributes = $data->attributes();
        $existing = $this->match($attributes['email'], $attributes['phone'], $attributes['country_code']);

        if ($existing === null) {
            return $this->createContact->handle($actor, $data, $owner, $team);
        }

        return DB::transaction(function () use ($existing, $attributes): Contact {
            $contact = Contact::query()->lockForUpdate()->findOrFail($existing->id);

            foreach ($attributes as $column => $value) {
                $current = $contact->getAttribute($column);

                if (($current === null || $current === '') && $value !== null && $value !== '') {
                    $contact->setAttribute($column, $value);
                }
            }

            $this->attributes->derive($contact);

            if ($contact->isDirty()) {
                $contact->save();
                DB::afterCommit(fn () => ContactUpdated::dispatch($contact->id));
            }

            return $contact;
        });
    }

    private function match(?string $email, ?string $phone, ?string $countryCode): ?Contact
    {
        if ($email !== null) {
            $contact = Contact::query()
                ->where('email_normalized', mb_strtolower($email))
                ->whereNull('merged_into_id')
                ->orderBy('id')
                ->first();

            if ($contact !== null) {
                return $contact;
            }
        }

        $e164 = $this->phones->toE164($phone, $countryCode);

        return $e164 === null ? null : Contact::query()
            ->where('phone_e164', $e164)
            ->whereNull('merged_into_id')
            ->orderBy('id')
            ->first();
    }
}
