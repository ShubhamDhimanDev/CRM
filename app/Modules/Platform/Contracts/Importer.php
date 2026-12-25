<?php

namespace App\Modules\Platform\Contracts;

use App\Models\User;
use App\Modules\Platform\Data\Imports\ImportField;
use App\Modules\Platform\Data\Imports\ImportOption;
use App\Modules\Platform\Data\Imports\ImportRow;
use App\Modules\Platform\Data\Imports\ImportRowResult;
use Illuminate\Validation\ValidationException;

/**
 * Imports one kind of record from a CSV file (DES-0007 "Importers", #14).
 * Platform reads the file, maps the columns, runs the rows on the `imports`
 * queue and writes the report; the importer handles one row at a time.
 */
interface Importer
{
    /**
     * Such as `contacts.contacts`, stored on the run.
     */
    public function key(): string;

    /**
     * What it imports, in the plural, such as "Contacts".
     */
    public function label(): string;

    /**
     * The key of the module it belongs to.
     */
    public function module(): string;

    /**
     * The permission to import.
     */
    public function permission(): string;

    /**
     * The morph alias of the records it makes, for the audit log.
     */
    public function recordType(): string;

    /**
     * The fields a column can go to, without those the user may not fill in.
     *
     * @return list<ImportField>
     */
    public function fields(User $user): array;

    /**
     * The fields of which at least one needs a column.
     *
     * @return non-empty-list<string>
     */
    public function identifyingFields(): array;

    /**
     * @return list<ImportOption>
     */
    public function options(): array;

    /**
     * Handles one row and commits what it saved, all of it or nothing. After
     * a crash the last row is offered again with the same `ImportRow::$key`.
     *
     * @throws ValidationException when the row is refused; its messages go in the report
     */
    public function import(ImportRow $row): ImportRowResult;
}
