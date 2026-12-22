<?php

namespace App\Modules\Platform\Data\Lists;

/**
 * A list's sort: a sortable column key and a direction (DES-0005 "URL and
 * request format"). In an address it is the key, with a leading `-` for
 * descending.
 */
final readonly class ListSort
{
    /**
     * @param  'asc'|'desc'  $direction
     */
    public function __construct(
        public string $column,
        public string $direction = 'asc',
    ) {}

    /**
     * `created_at` or `-created_at`; null for an empty string.
     */
    public static function fromQuery(string $value): ?self
    {
        $value = trim($value);

        if ($value === '' || $value === '-') {
            return null;
        }

        return str_starts_with($value, '-')
            ? new self(substr($value, 1), 'desc')
            : new self($value, 'asc');
    }

    /**
     * A stored `{column, direction}`; null when it is malformed.
     */
    public static function fromArray(mixed $value): ?self
    {
        if (! is_array($value) || ! is_string($value['column'] ?? null)) {
            return null;
        }

        return new self($value['column'], ($value['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc');
    }

    /**
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    public function toArray(): array
    {
        return ['column' => $this->column, 'direction' => $this->direction];
    }
}
