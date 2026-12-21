<?php

namespace App\Modules\Platform\Data;

/**
 * What `Actions\ApplyPack` did, section by section.
 */
final readonly class PackResult
{
    /**
     * @param  list<PackSectionResult>  $sections  In manifest order
     */
    public function __construct(
        public string $packKey,
        public string $version,
        public array $sections,
    ) {}

    public function changedAnything(): bool
    {
        foreach ($this->sections as $section) {
            if ($section->changedAnything()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sections no module seeds yet.
     *
     * @return list<string>
     */
    public function pendingSections(): array
    {
        return array_values(array_map(
            fn (PackSectionResult $section): string => $section->section,
            array_filter($this->sections, fn (PackSectionResult $section): bool => ! $section->seederRegistered),
        ));
    }

    /**
     * Items skipped until their dependency exists, as `<section>: <record key> (<reason>)`.
     *
     * @return list<string>
     */
    public function pendingItems(): array
    {
        $items = [];

        foreach ($this->sections as $section) {
            foreach ($section->pending as $recordKey => $reason) {
                $items[] = "{$section->section}: {$recordKey} ({$reason})";
            }
        }

        return $items;
    }

    public function createdCount(): int
    {
        return array_sum(array_map(fn (PackSectionResult $section): int => count($section->created), $this->sections));
    }

    public function adoptedCount(): int
    {
        return array_sum(array_map(fn (PackSectionResult $section): int => count($section->adopted), $this->sections));
    }
}
