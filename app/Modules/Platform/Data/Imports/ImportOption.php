<?php

namespace App\Modules\Platform\Data\Imports;

/**
 * A choice that holds for every row of an import, such as the owner of new
 * records: one of `$choices`, or yes or no when `$choices` is null.
 */
final readonly class ImportOption
{
    /**
     * @param  list<array{value: string, label: string}>|null  $choices
     * @param  string|bool|null  $default  A choice's value or null; true or false for yes or no
     * @param  string|null  $emptyLabel  What choosing nothing means; null when a choice is required
     */
    public function __construct(
        public string $key,
        public string $label,
        public ?array $choices = null,
        public string|bool|null $default = null,
        public ?string $emptyLabel = null,
        public ?string $help = null,
    ) {}

    public function isYesOrNo(): bool
    {
        return $this->choices === null;
    }
}
