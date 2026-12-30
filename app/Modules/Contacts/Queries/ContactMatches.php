<?php

namespace App\Modules\Contacts\Queries;

use App\Modules\Contacts\Contracts\PhoneNormalizer;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds the contact an email or phone number belongs to (DES-0007 "Lead
 * capture", #16), oldest first. Merged-away and deleted contacts are not
 * matched. Visibility is not applied: matching is install-wide (K5).
 */
class ContactMatches
{
    public function __construct(private readonly PhoneNormalizer $phones) {}

    /**
     * Compared again here, because to MySQL and MariaDB `josé@` and `jose@`
     * are the same text.
     */
    public function byEmail(?string $email): ?Contact
    {
        return $this->allByEmail($email)->first();
    }

    /**
     * Everybody with the address, such as a couple that shares one.
     *
     * @return Collection<int, Contact>
     */
    public function allByEmail(?string $email): Collection
    {
        $email = mb_strtolower(trim((string) $email));

        return $email === '' ? new Collection : Contact::query()
            ->where('email_normalized', $email)
            ->whereNull('merged_into_id')
            ->orderBy('id')
            ->get()
            ->filter(fn (Contact $contact): bool => $contact->email_normalized === $email)
            ->values();
    }

    public function byPhone(?string $phone, ?string $countryCode = null): ?Contact
    {
        $e164 = $this->phones->toE164($phone, $countryCode);

        return $e164 === null ? null : Contact::query()
            ->where('phone_e164', $e164)
            ->whereNull('merged_into_id')
            ->orderBy('id')
            ->first();
    }
}
