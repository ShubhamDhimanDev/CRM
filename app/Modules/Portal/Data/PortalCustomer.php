<?php

namespace App\Modules\Portal\Data;

/**
 * Who is signed in to the portal: whoever reads the mailbox of this address,
 * for every contact that has it.
 */
final readonly class PortalCustomer
{
    /**
     * @param  non-empty-list<int>  $contactIds
     * @param  string|null  $name  Null when several contacts share the address
     */
    public function __construct(
        public string $email,
        public array $contactIds,
        public ?string $name,
    ) {}
}
