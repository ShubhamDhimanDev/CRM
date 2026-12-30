<?php

namespace App\Modules\Platform\Data;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\CursorPaginator;

/**
 * One page of a list for the frontend type `CursorPaginated`. Use it and not
 * `through()`: Laravel makes the addresses of the next pages from the columns
 * the query sorts by, and `through()` puts rows without them in their place.
 */
final class CursorPage
{
    /**
     * @template TModel of Model
     * @template TRow
     *
     * @param  CursorPaginator<int, TModel>  $page
     * @param  Closure(TModel): TRow  $row
     * @return array{data: list<TRow>, prev_page_url: string|null, next_page_url: string|null}
     */
    public static function of(CursorPaginator $page, Closure $row): array
    {
        return [
            'data' => array_values(array_map($row, $page->items())),
            'prev_page_url' => $page->previousPageUrl(),
            'next_page_url' => $page->nextPageUrl(),
        ];
    }
}
