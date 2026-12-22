<?php

namespace App\Modules\Contacts\Actions;

use App\Modules\Contacts\Contracts\PhoneNormalizer;
use App\Modules\Contacts\Data\ContactData;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The shared rules of the contact Actions (DES-0007 "Contacts", K6): the
 * columns validated, the email trimmed and lower-cased into
 * `email_normalized`, the phone parsed into `phone_e164`, and the display
 * name set to the name, else the email, else the phone.
 */
class ContactAttributes
{
    public function __construct(private readonly PhoneNormalizer $phones) {}

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException keyed by snake_case column
     */
    public function validated(ContactData $data): array
    {
        $attributes = $data->attributes();

        Validator::make($attributes, [
            'first_name' => ['string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'postcode' => ['nullable', 'string', 'max:20'],
            'country_code' => ['nullable', 'string', 'size:2', 'regex:/^[A-Z]{2}$/'],
        ])->after(function ($validator) use ($data): void {
            if (! $data->identifiesSomeone()) {
                $validator->errors()->add('first_name', __('Enter a name, an email or a phone number.'));
            }
        })->validate();

        return $attributes;
    }

    /**
     * Sets the derived columns from the contact's current values.
     */
    public function derive(Contact $contact): void
    {
        $contact->email_normalized = $contact->email === null ? null : mb_strtolower(trim($contact->email));
        $contact->phone_e164 = $this->phones->toE164($contact->phone, $contact->country_code);

        $name = trim($contact->first_name.' '.($contact->last_name ?? ''));
        $contact->display_name = mb_substr($name !== '' ? $name : ($contact->email ?? $contact->phone ?? ''), 0, 255);
    }
}
