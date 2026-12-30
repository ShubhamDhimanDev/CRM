<?php

namespace App\Modules\Accounting\Data;

/**
 * One set of books at the accounting system.
 */
final readonly class AccountingOrganisation
{
    public function __construct(public string $id, public string $name) {}
}
