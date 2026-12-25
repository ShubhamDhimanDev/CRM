<?php

namespace App\Modules\Contacts\Queries;

use App\Modules\Contacts\Contracts\PhoneNormalizer;
use App\Modules\Contacts\Models\Contact;

/**
 * Finds the contact an email or phone number belongs to (DES-0007 "Lead
 * capture", #16), oldest first. Merged-away and deleted contacts are not
 * matched. Visibility is not applied: matching is install-wide (K5).
 */
class ContactMatches
{
    public function __construct(private readonly PhoneNormalizer $phones) {}

    public function byEmail(?string $email): ?Contact
    {
        $email = mb_strtolower(trim((string) $email));

        return $email === '' ? null : Contact::query()
            ->where('email_normalized', $email)
            ->whereNull('merged_into_id')
            ->orderBy('id')
            ->first();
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
