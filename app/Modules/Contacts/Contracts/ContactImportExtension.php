<?php

namespace App\Modules\Contacts\Contracts;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Data\Imports\ImportField;
use App\Modules\Platform\Data\Imports\ImportRow;

/**
 * Lets another module take its own details of a contact from an imported file
 * of contacts (DES-0033). Register the class with `ContactImportExtensions`.
 */
interface ContactImportExtension
{
    /**
     * @return list<ImportField> With keys that start with the key of the module
     */
    public function fields(): array;

    /**
     * Saves what the row says, in the transaction of the row. The contact may
     * have existed before.
     *
     * @return bool Whether it added something
     */
    public function import(Contact $contact, ImportRow $row): bool;
}
