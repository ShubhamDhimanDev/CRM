<?php

namespace App\Modules\Platform\Contracts;

/**
 * The modules that store money values (DES-0002 amendment 2026-12-14, P9;
 * DES-0009 M1).
 *
 * Bound as a singleton by Platform. The settings guards ask `anyStored()`
 * before they allow the currency or `prices_include_tax` to change, because
 * changing either would silently re-read every stored amount. No module
 * registers in M0; Pipelines is the first, in M1.
 */
final class MoneyValueRegistry
{
    /**
     * The error on a locked field (P9); there is no override in Phase 1.
     */
    public const string LOCKED_MESSAGE = 'This can no longer be changed because amounts have already been recorded.';

    /**
     * @var list<class-string<StoresMoneyValues>>
     */
    private array $stores = [];

    /**
     * @param  class-string<StoresMoneyValues>  $store
     */
    public function register(string $store): void
    {
        if (! in_array($store, $this->stores, true)) {
            $this->stores[] = $store;
        }
    }

    /**
     * The registered stores, in registration order.
     *
     * @return list<class-string<StoresMoneyValues>>
     */
    public function stores(): array
    {
        return $this->stores;
    }

    /**
     * Whether any registered module has stored a money value; stops at the first one.
     */
    public function anyStored(): bool
    {
        foreach ($this->stores as $store) {
            if (app($store)->hasStoredMoneyValues()) {
                return true;
            }
        }

        return false;
    }
}
