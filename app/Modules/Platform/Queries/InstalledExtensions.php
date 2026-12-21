<?php

namespace App\Modules\Platform\Queries;

/**
 * The installed client extensions (ADR-0006, ADR-0008 section 6): Composer
 * packages of type `crm-extension`, with the core majors each declares in
 * `extra.crm.core-majors`. Read from Composer's `installed.json`.
 */
class InstalledExtensions
{
    public const string PACKAGE_TYPE = 'crm-extension';

    public function __construct(private readonly ?string $installedJsonPath = null) {}

    /**
     * Extension package names with their declared core majors.
     *
     * @return array<string, list<int>>
     */
    public function all(): array
    {
        $path = $this->installedJsonPath ?? base_path('vendor/composer/installed.json');

        if (! is_file($path)) {
            return [];
        }

        $installed = json_decode((string) file_get_contents($path), true);
        $packages = is_array($installed) && is_array($installed['packages'] ?? null) ? $installed['packages'] : (is_array($installed) ? $installed : []);
        $extensions = [];

        foreach ($packages as $package) {
            if (! is_array($package) || ($package['type'] ?? null) !== self::PACKAGE_TYPE || ! is_string($package['name'] ?? null)) {
                continue;
            }

            $majors = $package['extra']['crm']['core-majors'] ?? [];

            $extensions[$package['name']] = array_values(array_map(intval(...), array_filter(
                is_array($majors) ? $majors : [],
                fn (mixed $major): bool => is_int($major) || (is_string($major) && ctype_digit($major)),
            )));
        }

        return $extensions;
    }
}
