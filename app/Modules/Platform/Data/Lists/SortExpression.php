<?php

namespace App\Modules\Platform\Data\Lists;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;

/**
 * One aliased select expression of the NULL-safe list sort
 * (`ListColumn::nullSafeSort()`). Its SQL names a column only through the
 * query grammar's `wrap()` and holds no user input, so it is safe raw SQL;
 * `cursorPaginate()` reads the alias back to compare the next page.
 */
final readonly class SortExpression implements Expression
{
    /**
     * @param  string  $column  The column, already wrapped by the grammar
     * @param  'empty'|'value'  $part  The "has no value" flag or the value with a fallback
     * @param  string  $fallback  A fixed SQL literal of the column's type
     */
    private function __construct(
        private string $column,
        private string $part,
        private string $fallback,
    ) {}

    /**
     * `1` for rows without a value, else `0`, as `list_sort_empty`.
     */
    public static function emptyFlag(string $wrappedColumn): self
    {
        return new self($wrappedColumn, 'empty', '');
    }

    /**
     * The value, or the fallback for rows without one, as `list_sort_value`.
     */
    public static function value(string $wrappedColumn, string $fallback): self
    {
        return new self($wrappedColumn, 'value', $fallback);
    }

    public function getValue(Grammar $grammar): string
    {
        return $this->part === 'empty'
            ? "(CASE WHEN {$this->column} IS NULL THEN 1 ELSE 0 END) as list_sort_empty"
            : "COALESCE({$this->column}, {$this->fallback}) as list_sort_value";
    }
}
