<?php

namespace App\Modules\Contacts\Queries;

use App\Modules\Contacts\Data\ContactData;
use App\Modules\Platform\Data\Imports\ImportField;
use App\Modules\Platform\Data\Imports\ImportRow;

/**
 * A contact's own details in an imported file (DES-0007 "Importers", #14),
 * for the importers of contacts and of leads.
 */
class ContactImportFields
{
    /**
     * The fields that tell who a contact is; one of them needs a column.
     */
    public const array IDENTIFYING = ['contact.name', 'contact.first_name', 'contact.last_name', 'contact.email', 'contact.phone'];

    /**
     * @return list<ImportField>
     */
    public function fields(): array
    {
        $group = __('Contact');
        $field = fn (string $column, string $label, string ...$aliases): ImportField => new ImportField('contact.'.$column, $label, $group, array_values($aliases));

        return [
            $field('name', __('Full name'), 'name', 'contact', 'contact name', 'customer', 'customer name', 'client name'),
            $field('first_name', __('First name'), 'given name', 'forename'),
            $field('last_name', __('Last name'), 'surname', 'family name'),
            $field('email', __('Email'), 'email address', 'e-mail', 'contact email'),
            $field('phone', __('Phone'), 'phone number', 'mobile', 'mobile number', 'mobile phone', 'telephone', 'contact phone'),
            $field('address_line1', __('Address'), 'address 1', 'street', 'street address'),
            $field('address_line2', __('Address, second line'), 'address 2'),
            $field('locality', __('Town or suburb'), 'suburb', 'town', 'city'),
            $field('region', __('State or region'), 'state', 'province', 'county'),
            $field('postcode', __('Postcode'), 'post code', 'postal code', 'zip', 'zip code'),
            $field('country_code', __('Country code'), 'country'),
        ];
    }

    /**
     * The contact in the row. A full name is split after its first word when
     * the row has no first or last name of its own.
     */
    public function contact(ImportRow $row): ContactData
    {
        $firstName = $row->text('contact.first_name');
        $lastName = $row->text('contact.last_name');

        if ($firstName === null && $lastName === null) {
            [$firstName, $lastName] = array_pad(preg_split('/\s+/u', $row->text('contact.name') ?? '', 2) ?: [], 2, null);
        }

        return new ContactData(
            firstName: $firstName ?? '',
            lastName: $lastName,
            email: $row->text('contact.email'),
            phone: $row->text('contact.phone'),
            addressLine1: $row->text('contact.address_line1'),
            addressLine2: $row->text('contact.address_line2'),
            locality: $row->text('contact.locality'),
            region: $row->text('contact.region'),
            postcode: $row->text('contact.postcode'),
            countryCode: $row->text('contact.country_code'),
        );
    }
}
