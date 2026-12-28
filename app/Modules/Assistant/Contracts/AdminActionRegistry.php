<?php

namespace App\Modules\Assistant\Contracts;

use App\Modules\Assistant\Data\AdminAction;
use InvalidArgumentException;

/**
 * The actions Claude may use (DES-0014).
 *
 * Bound as a singleton. The actions of the core are listed in
 * `Mcp\CoreActions` and `Mcp\RecordActions`; extensions add their own from their service provider's
 * `boot()`, through `callAfterResolving`. A route that is not registered
 * cannot be used.
 */
final class AdminActionRegistry
{
    /**
     * @var array<string, AdminAction>
     */
    private array $actions = [];

    /**
     * @throws InvalidArgumentException when an action is already registered
     */
    public function add(AdminAction ...$actions): void
    {
        foreach ($actions as $action) {
            if (isset($this->actions[$action->route])) {
                throw new InvalidArgumentException("Admin action [{$action->route}] is already registered.");
            }

            $this->actions[$action->route] = $action;
        }
    }

    /**
     * @return array<string, AdminAction>
     */
    public function all(): array
    {
        return $this->actions;
    }

    public function get(string $name): ?AdminAction
    {
        return $this->actions[$name] ?? null;
    }
}
