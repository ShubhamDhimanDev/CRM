<?php

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Data\CrmVersion;
use App\Modules\Platform\Data\PackManifest;
use InvalidArgumentException;

/**
 * Finds industry packs and reads their files (DES-0006 P3 "Pack format").
 *
 * A pack is a folder `<pack-key>/` holding `manifest.php` and one PHP file
 * per section, each returning plain arrays; the core packs live in
 * `app/Modules/Platform/Packs`. Bound as a singleton by Platform; another
 * folder of packs can be added with `addPath()`. The implicit `core` pack
 * holds module defaults applied to every install.
 */
final class PackRegistry
{
    /**
     * The pack of module defaults that every install gets.
     */
    public const string CORE = 'core';

    public const string KEY_PATTERN = '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D';

    public const string SECTION_PATTERN = '/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/D';

    /**
     * @var list<string>
     */
    private array $paths;

    public function __construct()
    {
        $this->paths = [dirname(__DIR__).DIRECTORY_SEPARATOR.'Packs'];
    }

    /**
     * Adds a folder whose sub-folders are packs.
     */
    public function addPath(string $path): void
    {
        $this->paths[] = rtrim($path, '/\\');
    }

    /**
     * The industry pack keys offered at install (without `core`), sorted.
     *
     * @return list<string>
     */
    public function industryPacks(): array
    {
        $keys = array_keys($this->directories());
        $keys = array_values(array_filter($keys, fn (string $key): bool => $key !== self::CORE));
        sort($keys);

        return $keys;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->directories());
    }

    /**
     * The pack's validated manifest.
     *
     * @throws InvalidArgumentException when the pack does not exist or its manifest is malformed
     */
    public function manifest(string $key): PackManifest
    {
        $directory = $this->directories()[$key] ?? throw new InvalidArgumentException("Pack [{$key}] does not exist.");
        $manifest = require $directory.DIRECTORY_SEPARATOR.'manifest.php';

        if (! is_array($manifest)) {
            throw new InvalidArgumentException("The manifest of pack [{$key}] must return an array.");
        }

        $errors = [];
        $coreMajors = $manifest['core_majors'] ?? null;
        $sections = $manifest['sections'] ?? null;
        $version = $manifest['version'] ?? null;

        if (($manifest['key'] ?? null) !== $key) {
            $errors[] = "`key` must be [{$key}], the folder name";
        }

        if (! is_string($manifest['label'] ?? null) || trim($manifest['label']) === '') {
            $errors[] = '`label` must be a non-empty string';
        }

        if (! is_string($version) || ! CrmVersion::isValid($version)) {
            $errors[] = '`version` must be MAJOR.MINOR.PATCH';
        }

        if (! is_array($coreMajors) || $coreMajors === [] || ! array_is_list($coreMajors) || array_filter($coreMajors, fn (mixed $major): bool => ! is_int($major) || $major < 1) !== []) {
            $errors[] = '`core_majors` must be a non-empty list of majors';
        }

        if (! is_array($sections) || ! array_is_list($sections) || array_filter($sections, fn (mixed $section): bool => ! is_string($section) || preg_match(self::SECTION_PATTERN, $section) !== 1) !== []
            || count(array_unique($sections)) !== count($sections)) {
            $errors[] = '`sections` must be a list of distinct snake_case section names';
        }

        if ($errors !== []) {
            throw new InvalidArgumentException("The manifest of pack [{$key}] is invalid: ".implode('; ', $errors).'.');
        }

        /** @var list<int> $coreMajors */
        /** @var list<string> $sections */
        /** @var string $version */
        return new PackManifest(
            key: $key,
            label: $manifest['label'],
            description: is_string($manifest['description'] ?? null) ? $manifest['description'] : '',
            version: $version,
            coreMajors: $coreMajors,
            sections: $sections,
            directory: $directory,
        );
    }

    /**
     * The items of one section; a section without a file has no items yet.
     *
     * @return list<array<string, mixed>>
     *
     * @throws InvalidArgumentException when the file does not return a list of arrays
     */
    public function items(PackManifest $manifest, string $section): array
    {
        $file = $manifest->directory.DIRECTORY_SEPARATOR.$section.'.php';

        if (! is_file($file)) {
            return [];
        }

        $items = require $file;

        if (! is_array($items) || ! array_is_list($items) || array_filter($items, fn (mixed $item): bool => ! is_array($item)) !== []) {
            throw new InvalidArgumentException("Section [{$section}] of pack [{$manifest->key}] must return a list of items.");
        }

        /** @var list<array<string, mixed>> $items */
        return $items;
    }

    /**
     * Pack folders keyed by pack key.
     *
     * @return array<string, string>
     *
     * @throws InvalidArgumentException when two folders hold the same pack key
     */
    private function directories(): array
    {
        $directories = [];

        foreach ($this->paths as $path) {
            foreach (glob($path.DIRECTORY_SEPARATOR.'*'.DIRECTORY_SEPARATOR.'manifest.php') ?: [] as $manifest) {
                $directory = dirname($manifest);
                $key = basename($directory);

                if (preg_match(self::KEY_PATTERN, $key) !== 1) {
                    continue;
                }

                if (array_key_exists($key, $directories)) {
                    throw new InvalidArgumentException("Pack [{$key}] exists in two folders: [{$directories[$key]}] and [{$directory}].");
                }

                $directories[$key] = $directory;
            }
        }

        return $directories;
    }
}
