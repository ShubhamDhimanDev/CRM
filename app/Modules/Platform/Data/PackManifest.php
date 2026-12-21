<?php

namespace App\Modules\Platform\Data;

/**
 * A pack's `manifest.php` (DES-0006 "Pack format").
 */
final readonly class PackManifest
{
    /**
     * @param  string  $key  The pack key, equal to its folder name, for example `mobile-service`
     * @param  string  $version  The pack version, `MAJOR.MINOR.PATCH`
     * @param  list<int>  $coreMajors  The core majors the pack works with
     * @param  list<string>  $sections  Section names in the order they are applied
     * @param  string  $directory  The folder holding the section files
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $description,
        public string $version,
        public array $coreMajors,
        public array $sections,
        public string $directory,
    ) {}

    public function supportsCoreMajor(int $major): bool
    {
        return in_array($major, $this->coreMajors, true);
    }
}
