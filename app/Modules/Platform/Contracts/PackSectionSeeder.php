<?php

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\SeededRecord;

/**
 * Seeds one pack section into the data of the module that owns it (DES-0006
 * P4 "Section seeders"). Register the class in `PackSectionRegistry` from the
 * owning module's provider; a section nobody registers is reported as
 * pending and applied by a later `crm:upgrade`.
 *
 * `Actions\ApplyPack` validates every item with `rules()` before anything is
 * written, then for each item not seeded before: skips it while
 * `pendingReason()` names a missing dependency, adopts the record `find()`
 * returns, or calls `create()`. A seeder never updates a record an admin
 * changed.
 */
interface PackSectionSeeder
{
    /**
     * The section name, which is also the section file name, for example `pipelines`.
     */
    public static function section(): string;

    /**
     * The key of the module that owns the section's data.
     */
    public static function module(): string;

    /**
     * Validation rules for one item (array-style rules). Every item also needs a string `key`.
     *
     * @return array<string, mixed>
     */
    public function rules(): array;

    /**
     * The key stored in `pack_records`, unique within the section.
     *
     * @param  array<string, mixed>  $item
     */
    public function recordKey(array $item): string;

    /**
     * Why the item cannot be seeded yet (a record type or module that does
     * not exist yet, or a value an existing record holds), or null when it
     * can. Reported by both commands and by `crm:upgrade --dry-run`.
     *
     * @param  array<string, mixed>  $item
     */
    public function pendingReason(array $item): ?string;

    /**
     * The existing record with the item's key, which is kept as it is
     * (`adopted`), or null when the item is to be created.
     *
     * @param  array<string, mixed>  $item
     */
    public function find(array $item): ?SeededRecord;

    /**
     * Creates the record through the module's own Action, with a null actor.
     *
     * @param  array<string, mixed>  $item
     */
    public function create(array $item, PackContext $context): SeededRecord;
}
