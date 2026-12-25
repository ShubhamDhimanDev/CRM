<?php

namespace App\Modules\Platform\Contracts;

use App\Models\User;
use App\Modules\Platform\Data\SearchResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Searches one record type (DES-0007 K11): for the top-bar search and for
 * the search box of the type's list, so both find the same records.
 */
interface SearchProvider
{
    /**
     * The record type alias, for example `contacts.contact`.
     */
    public function key(): string;

    /**
     * The heading over its results.
     */
    public function label(): string;

    /**
     * The owning module; the provider is left out while it is off.
     */
    public function module(): string;

    /**
     * The view permission, without a scope for a scoped one.
     */
    public function permission(): string;

    /**
     * Limits a query of the record type to the records the term finds. It
     * does not apply visibility: the caller's query does.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public function constrain(Builder $query, string $term): void;

    /**
     * The best matches the user may see (`visibleTo`).
     *
     * @return list<SearchResult>
     */
    public function results(User $user, string $term, int $limit): array;
}
