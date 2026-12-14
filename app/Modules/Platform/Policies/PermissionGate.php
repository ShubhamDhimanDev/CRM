<?php

namespace App\Modules\Platform\Policies;

use App\Models\User;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Enums\DefaultRole;

/**
 * Platform's one `Gate::before` rule (DES-0003 A1, "Gate order").
 *
 * Steps, in order:
 *
 * 1. Deny abilities of disabled modules, before the Owner rule, so not even
 *    the Owner reaches a disabled module (ADR-0009 section 5). The ability
 *    is mapped to its module by its permission name when it is a registered
 *    permission (`quotes.quote.send` -> `quotes`), else by the module that
 *    owns the first argument, a model or a class name, through its root
 *    namespace (`can('update', $quote)` with an
 *    `App\Modules\Quotes\Models\Quote` -> `quotes`). Abilities that map to
 *    no registered module (shared-kernel models, plain gate abilities) pass
 *    on to the next step.
 * 2. Allow the active Owner every ability.
 * 3. Answer registered permission names from the user's roles (spatie's
 *    cached map; users hold no direct permissions).
 * 4. Otherwise return null, so policies decide.
 *
 * Spatie's own gate hook is off (`permission.register_permission_check_method`),
 * so a permission stored in the database but not declared in code grants nothing.
 */
class PermissionGate
{
    public function __construct(
        private PermissionRegistry $registry,
        private ModuleRegistry $modules,
    ) {}

    /**
     * @param  array<array-key, mixed>  $arguments  The arguments of the check, for example the model of a policy ability
     */
    public function before(User $user, string $ability, array $arguments = []): ?bool
    {
        $module = $this->moduleOf($ability, $arguments);

        if ($module !== null && ! $this->modules->isEnabled($module)) {
            return false;
        }

        if (DefaultRole::isActiveOwner($user)) {
            return true;
        }

        if ($this->registry->has($ability)) {
            return $user->checkPermissionTo($ability);
        }

        return null;
    }

    /**
     * The registered module an ability belongs to (DES-0003 "Gate order"), or null.
     *
     * @param  array<array-key, mixed>  $arguments
     */
    private function moduleOf(string $ability, array $arguments): ?string
    {
        $module = $this->registry->moduleOf($ability);

        if ($module !== null && $this->modules->has($module)) {
            return $module;
        }

        $subject = $arguments === [] ? null : $arguments[array_key_first($arguments)];

        if (is_object($subject) || (is_string($subject) && class_exists($subject))) {
            return $this->modules->moduleOfClass($subject);
        }

        return null;
    }
}
