<?php

namespace App\Modules\Contacts\Http\Requests;

use App\Modules\Contacts\Data\ContactData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the contact form's shape: the details, custom field values
 * (checked by `SaveCustomFieldValues` against each field's rules) and tag
 * names. `CreateContact` and `UpdateContact` validate the details again and
 * require a name, an email or a phone. The controller authorises.
 */
class ContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'postcode' => ['nullable', 'string', 'max:20'],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            'company_id' => ['sometimes', 'nullable', 'integer'],
            'custom_fields' => ['sometimes', 'array'],
            'tags' => ['sometimes', 'array', 'max:50'],
            'tags.*' => ['string', 'max:50'],
        ];
    }

    public function toData(): ContactData
    {
        $text = fn (string $key): ?string => is_string($value = $this->validated($key)) ? $value : null;

        return new ContactData(
            firstName: $text('first_name') ?? '',
            lastName: $text('last_name'),
            email: $text('email'),
            phone: $text('phone'),
            addressLine1: $text('address_line1'),
            addressLine2: $text('address_line2'),
            locality: $text('locality'),
            region: $text('region'),
            postcode: $text('postcode'),
            countryCode: $text('country_code'),
        );
    }

    /**
     * The custom field values sent, keyed by field key; null when the form
     * sent none.
     *
     * @return array<string, mixed>|null
     */
    public function customFieldValues(): ?array
    {
        $values = $this->validated('custom_fields');

        return is_array($values) ? $values : null;
    }

    /**
     * The tag names sent; null when the form sent none.
     *
     * @return list<string>|null
     */
    public function tagNames(): ?array
    {
        $tags = $this->validated('tags');

        return is_array($tags) ? array_values(array_filter($tags, is_string(...))) : null;
    }
}
