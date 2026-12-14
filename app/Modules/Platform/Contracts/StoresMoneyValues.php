<?php

namespace App\Modules\Platform\Contracts;

/**
 * Implemented by one Query class in each module that stores money values
 * (DES-0002 amendment 2026-12-14, P9).
 *
 * The module runs its own query (one `exists()` per table), so Platform
 * never reads another module's tables. Register the class with
 * `MoneyValueRegistry` from the module provider's `boot()`, whether or not
 * the module is enabled: a disabled module keeps its data.
 */
interface StoresMoneyValues
{
    /**
     * Whether the module has stored at least one money value.
     */
    public function hasStoredMoneyValues(): bool;
}
