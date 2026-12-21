<?php

namespace App\Modules\Platform\Data;

use App\Modules\Platform\Models\PackRecord;

/**
 * What a section seeder may read while it creates a pack item (DES-0006
 * "Section seeders"): the pack being applied, the install answers and the
 * records earlier sections seeded.
 */
final readonly class PackContext
{
    /**
     * @param  array<string, mixed>  $answers  The install answers (no secrets), on install and on every upgrade
     */
    public function __construct(
        public string $packKey,
        public string $packVersion,
        public array $answers = [],
    ) {}

    /**
     * The record an item of this pack was seeded into, for example the
     * pipeline a lost reason belongs to.
     */
    public function seeded(string $section, string $recordKey): ?PackRecord
    {
        return PackRecord::query()
            ->where('pack_key', $this->packKey)
            ->where('section', $section)
            ->where('record_key', $recordKey)
            ->first();
    }
}
