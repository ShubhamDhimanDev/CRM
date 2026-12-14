<?php

namespace App\Modules\Platform\Contracts;

/**
 * Reads install-wide settings (DES-0002 S4): every group comes from one
 * cache entry, memoised for the current request or job.
 *
 * Brand, regional and business values are read only through this contract,
 * never from `config()`.
 */
interface Settings
{
    /**
     * The typed group: stored values merged over the group's defaults.
     *
     * @template T of SettingsGroup
     *
     * @param  class-string<T>  $group
     * @return T
     */
    public function get(string $group): SettingsGroup;

    /**
     * Forgets the cached and memoised values, so the next read loads them
     * from the database. `Actions\UpdateSettings` calls it after commit.
     */
    public function forget(): void;

    /**
     * Drops the values memoised in this request or job but keeps the shared
     * cache; called when a database transaction rolls back.
     */
    public function forgetMemoised(): void;
}
