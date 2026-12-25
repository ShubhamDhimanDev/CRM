<?php

namespace App\Modules\Platform\Data\Imports;

/**
 * A field a column of an imported file can go to.
 */
final readonly class ImportField
{
    /**
     * @param  string  $key  Such as `contact.email` or `cf.vehicle_make`
     * @param  string  $group  The heading it is listed under when mapping columns
     * @param  list<string>  $aliases  Other column names that mean this field, for the suggested mapping
     * @param  bool  $takesSeveral  Whether more than one column can go to it
     * @param  bool  $isRequired  Whether a new record without it is rejected
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $group,
        public array $aliases = [],
        public bool $takesSeveral = false,
        public bool $isRequired = false,
    ) {}
}
