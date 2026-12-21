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
 *    the Owner reaches a disabled module (ADR-0009 section 5). A check is
 *    refused when any module it touches is off: the one its name starts with
 *    (`quotes.quote.send` -> `quotes`), and the ones that own its arguments,
 *    models or class names, through their root namespace (`can('update',
 *    $quote)` with an `App\Modules\Quotes\Models\Quote` -> `quotes`). A
 *    check that touches no registered module (shared-kernel models, plain
 *    gate abilities) passes on to the next step. This is the only step for
 *    guests: public pages with `?User` policies need it too.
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
     * @param  User|null  $user  Null for a guest
     * @param  array<array-key, mixed>  $arguments  The arguments of the check, for example the model of a policy ability
     */
    public function before(?User $user, string $ability, array $arguments = []): ?bool
    {
        if ($this->touchesDisabledModule($ability, $arguments)) {
            return false;
        }

        if ($user === null) {
            return null;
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
     * Whether the ability or one of its arguments belongs to a module that is
     * switched off (DES-0003 "Gate order").
     *
     * @param  array<array-key, mixed>  $arguments
     */
    private function touchesDisabledModule(string $ability, array $arguments): bool
    {
        $module = strstr($ability, '.', before_needle: true);

        if ($module !== false && $this->modules->has($module) && ! $this->modules->isEnabled($module)) {
            return true;
        }

        foreach ($arguments as $argument) {
            if (! is_object($argument) && ! (is_string($argument) && class_exists($argument))) {
                continue;
            }

            $owner = $this->modules->moduleOfClass($argument);

            if ($owner !== null && ! $this->modules->isEnabled($owner)) {
                return true;
            }
        }

        return false;
    }
}
