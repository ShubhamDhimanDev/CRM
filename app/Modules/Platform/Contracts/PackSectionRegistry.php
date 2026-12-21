<?php

namespace App\Modules\Platform\Contracts;

use InvalidArgumentException;

/**
 * The pack section seeders and the settings groups packs may set (DES-0006
 * P4). Bound as a singleton by Platform; each module registers its seeders
 * and its settings group classes from its provider when it is built
 * (Pipelines, Communications, Automation, Catalogue in M1-M3).
 *
 * Seeders are registered by class and resolved from the container each time
 * they are used, so a seeder never keeps request- or job-scoped services.
 */
final class PackSectionRegistry
{
    /**
     * Seeder classes keyed by section name.
     *
     * @var array<string, class-string<PackSectionSeeder>>
     */
    private array $seeders = [];

    /**
     * Settings group classes keyed by group key.
     *
     * @var array<string, class-string<SettingsGroup>>
     */
    private array $settingsGroups = [];

    /**
     * @param  class-string<PackSectionSeeder>  ...$seeders
     *
     * @throws InvalidArgumentException when a class is not a seeder or its section is taken
     */
    public function register(string ...$seeders): void
    {
        foreach ($seeders as $seeder) {
            if (! is_subclass_of($seeder, PackSectionSeeder::class)) {
                throw new InvalidArgumentException("[{$seeder}] must implement ".PackSectionSeeder::class.'.');
            }

            $section = $seeder::section();

            if (array_key_exists($section, $this->seeders)) {
                throw new InvalidArgumentException("Pack section [{$section}] already has a seeder: [{$this->seeders[$section]}].");
            }

            $this->seeders[$section] = $seeder;
        }
    }

    public function has(string $section): bool
    {
        return array_key_exists($section, $this->seeders);
    }

    /**
     * The section's seeder, resolved from the container, or null when no module seeds it yet.
     */
    public function seeder(string $section): ?PackSectionSeeder
    {
        $class = $this->seeders[$section] ?? null;

        return $class === null ? null : app($class);
    }

    /**
     * Lets packs set fields of these settings groups through their `settings` section.
     *
     * @param  class-string<SettingsGroup>  ...$groups
     *
     * @throws InvalidArgumentException when a group key is registered twice
     */
    public function registerSettingsGroups(string ...$groups): void
    {
        foreach ($groups as $group) {
            $key = $group::group();

            if (array_key_exists($key, $this->settingsGroups)) {
                throw new InvalidArgumentException("Settings group [{$key}] is already registered for packs.");
            }

            $this->settingsGroups[$key] = $group;
        }
    }

    /**
     * The registered group class for a `<group>.<field>` item key, or null
     * when the group's module has not registered it (yet).
     *
     * @return array{class-string<SettingsGroup>, string}|null The group class and the field name
     */
    public function settingsFieldOf(string $itemKey): ?array
    {
        foreach ($this->settingsGroups as $groupKey => $group) {
            if (str_starts_with($itemKey, $groupKey.'.')) {
                return [$group, substr($itemKey, strlen($groupKey) + 1)];
            }
        }

        return null;
    }
}
