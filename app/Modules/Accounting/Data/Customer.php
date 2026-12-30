<?php

namespace App\Modules\Accounting\Data;

use App\Modules\Accounting\Enums\LinkType;

/**
 * Whom an invoice was issued to, from the copy the invoice keeps.
 */
final readonly class Customer
{
    /**
     * @param  LinkType  $type  A contact or a company
     * @param  int  $id  Of the contact or company in the CRM
     */
    public function __construct(
        public LinkType $type,
        public int $id,
        public string $name,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $addressLine1 = null,
        public ?string $addressLine2 = null,
        public ?string $locality = null,
        public ?string $region = null,
        public ?string $postcode = null,
        public ?string $countryCode = null,
        public ?string $businessNumber = null,
    ) {}

    /**
     * The CRM's own reference, for example `crm-company-7`.
     */
    public function reference(): string
    {
        return "crm-{$this->type->value}-{$this->id}";
    }

    /**
     * Changes when something the accounting system gets changes.
     */
    public function fingerprint(): string
    {
        return hash('sha256', json_encode(get_object_vars($this), JSON_THROW_ON_ERROR));
    }
}
