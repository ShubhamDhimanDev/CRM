<?php

namespace App\Modules\Platform\Data\Imports;

use App\Models\User;

/**
 * One row of an imported file, for an `Importer`: the values of the mapped
 * columns by field key, without the empty ones.
 */
final readonly class ImportRow
{
    /**
     * @param  string  $key  The same each time this row is offered, and unique among all imports
     * @param  array<string, non-empty-list<string>>  $values
     * @param  array<string, string>  $cells  The whole row by column name, without the empty cells
     * @param  array<string, string|bool|null>  $options
     */
    public function __construct(
        public string $key,
        public array $values,
        public array $cells,
        public array $options,
        public User $user,
    ) {}

    /**
     * The first value for the field; null when there is none.
     */
    public function text(string $field): ?string
    {
        return $this->values[$field][0] ?? null;
    }

    /**
     * Every value for the field, one for each filled column mapped to it.
     *
     * @return list<string>
     */
    public function texts(string $field): array
    {
        return $this->values[$field] ?? [];
    }

    /**
     * The values for a field that holds a list, which a cell separates with
     * commas or semicolons.
     *
     * @return list<string>
     */
    public function items(string $field): array
    {
        $items = [];

        foreach ($this->texts($field) as $text) {
            foreach (preg_split('/[,;]/', $text) ?: [] as $item) {
                $items[] = trim($item);
            }
        }

        return array_values(array_unique(array_filter($items, fn (string $item): bool => $item !== '')));
    }

    /**
     * The value of a yes or no option.
     */
    public function isOn(string $option): bool
    {
        return ($this->options[$option] ?? null) === true;
    }

    /**
     * The id chosen for an option; null when nothing was chosen.
     */
    public function id(string $option): ?int
    {
        $value = $this->options[$option] ?? null;

        return is_string($value) && ctype_digit($value) ? (int) $value : null;
    }
}
