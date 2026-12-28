<?php

namespace App\Modules\Contacts\Queries;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;

/**
 * The contacts that are probably the same person (DES-0007 "Duplicates and
 * merge", #16): the same normalised email or E.164 phone number, as far as
 * the user may see them, oldest first.
 */
class DuplicateCandidates
{
    /**
     * Per email and phone number: a shared one, such as a reception's, can
     * belong to many.
     */
    public const int LIMIT = 20;

    /**
     * @return list<array{contact: Contact, matches: list<'email'|'phone'>}>
     */
    public function handle(Contact $contact, User $user): array
    {
        $found = [];
        $lookups = ['email' => ['email_normalized', $contact->email_normalized], 'phone' => ['phone_e164', $contact->phone_e164]];

        foreach ($lookups as $match => [$column, $value]) {
            if ($value === null || $value === '') {
                continue;
            }

            $candidates = Contact::query()
                ->with('owner:id,name')
                ->visibleTo($user, Contact::VIEW_PERMISSION)
                ->where($column, $value)
                ->whereKeyNot($contact->id)
                ->whereNull('merged_into_id')
                ->orderBy('id')
                ->limit(self::LIMIT)
                ->get()
                // To MySQL and MariaDB letters with and without an accent are the same.
                ->filter(fn (Contact $candidate): bool => $candidate->getAttribute($column) === $value);

            foreach ($candidates as $candidate) {
                $found[$candidate->id] ??= ['contact' => $candidate, 'matches' => []];
                $found[$candidate->id]['matches'][] = $match;
            }
        }

        ksort($found);

        return array_values($found);
    }
}
