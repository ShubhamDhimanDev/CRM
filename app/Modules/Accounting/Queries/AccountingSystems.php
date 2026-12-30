<?php

namespace App\Modules\Accounting\Queries;

use App\Modules\Accounting\Contracts\AccountingSystem;
use Illuminate\Contracts\Container\Container;

/**
 * The accounting system the client uses: the first one that is connected.
 */
class AccountingSystems
{
    public function __construct(private readonly Container $container) {}

    public function connected(): ?AccountingSystem
    {
        foreach ($this->container->tagged(AccountingSystem::class) as $system) {
            if ($system instanceof AccountingSystem && $system->isAvailable()) {
                return $system;
            }
        }

        return null;
    }
}
