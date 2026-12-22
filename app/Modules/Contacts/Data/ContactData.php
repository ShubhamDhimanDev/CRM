<?php

namespace App\Modules\Contacts\Data;

/**
 * A contact's own details as entered (DES-0007 "Contacts"), for
 * `CreateContact`, `UpdateContact` and `FindOrCreateContact`. The Actions
 * normalise the email and phone and set the display name.
 */
final readonly class ContactData
{
    public function __construct(
        public string $firstName = '',
        public ?string $lastName = null,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $addressLine1 = null,
        public ?string $addressLine2 = null,
        public ?string $locality = null,
        public ?string $region = null,
        public ?string $postcode = null,
        public ?string $countryCode = null,
    ) {}

    /**
     * The contact's columns, trimmed, with empty strings as null (the first
     * name stays a string).
     *
     * @return array{first_name: string, last_name: string|null, email: string|null, phone: string|null, address_line1: string|null, address_line2: string|null, locality: string|null, region: string|null, postcode: string|null, country_code: string|null}
     */
    public function attributes(): array
    {
        $tidy = fn (?string $value): ?string => $value === null || trim($value) === '' ? null : trim($value);

        return [
            'first_name' => trim($this->firstName),
            'last_name' => $tidy($this->lastName),
            'email' => $tidy($this->email),
            'phone' => $tidy($this->phone),
            'address_line1' => $tidy($this->addressLine1),
            'address_line2' => $tidy($this->addressLine2),
            'locality' => $tidy($this->locality),
            'region' => $tidy($this->region),
            'postcode' => $tidy($this->postcode),
            'country_code' => ($code = $tidy($this->countryCode)) === null ? null : strtoupper($code),
        ];
    }

    /**
     * Whether it names anyone: a name, an email or a phone.
     */
    public function identifiesSomeone(): bool
    {
        $attributes = $this->attributes();

        return $attributes['first_name'] !== '' || $attributes['last_name'] !== null || $attributes['email'] !== null || $attributes['phone'] !== null;
    }
}
