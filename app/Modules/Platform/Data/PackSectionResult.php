<?php

namespace App\Modules\Platform\Data;

/**
 * What applying one pack section did (DES-0006 "ApplyPack").
 */
final readonly class PackSectionResult
{
    /**
     * @param  bool  $seederRegistered  False when no module seeds the section yet; the whole section is pending
     * @param  list<string>  $created  Record keys created now
     * @param  list<string>  $adopted  Record keys that already existed and were kept
     * @param  array<string, string>  $pending  Record keys skipped until their dependency exists, with the reason
     * @param  int  $alreadySeeded  Items seeded by an earlier run
     */
    public function __construct(
        public string $section,
        public bool $seederRegistered,
        public array $created = [],
        public array $adopted = [],
        public array $pending = [],
        public int $alreadySeeded = 0,
    ) {}

    public function changedAnything(): bool
    {
        return $this->created !== [] || $this->adopted !== [];
    }
}
