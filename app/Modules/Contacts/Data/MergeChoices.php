<?php

namespace App\Modules\Contacts\Data;

use App\Modules\Contacts\Enums\MergeSide;

/**
 * Which contact's values a merge keeps (DES-0007 "Duplicates and merge",
 * K6). A choice is followed even when that contact has no value. Without a
 * choice the survivor's value stays, or, when it has none, the merged
 * contact's is taken.
 */
final readonly class MergeChoices
{
    /**
     * What is chosen as one, with its columns: half of one name or address
     * and half of another would be nobody's.
     *
     * @var array<string, list<string>>
     */
    public const array FIELDS = [
        'name' => ['first_name', 'last_name'],
        'email' => ['email'],
        'phone' => ['phone'],
        'address' => ['address_line1', 'address_line2', 'locality', 'region', 'postcode', 'country_code'],
        'company' => ['company_id'],
        'owner' => ['owner_id', 'team_id'],
    ];

    /**
     * @param  array<string, MergeSide>  $fields  By key of `FIELDS`
     * @param  array<string, MergeSide>  $customFields  By custom field key
     */
    public function __construct(
        public array $fields = [],
        public array $customFields = [],
    ) {}
}
