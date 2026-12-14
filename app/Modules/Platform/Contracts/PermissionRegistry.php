<?php

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\VisibilityScope;
use InvalidArgumentException;

/**
 * The permissions every module declares in code (ADR-0009 section 1,
 * DES-0003 "Permission registry").
 *
 * Bound as a singleton by Platform. Each module (and extension) registers its
 * declarations from its service provider's `boot()`; `Actions\SyncPermissions`
 * stores them in spatie's table and the Platform gate answers checks of
 * registered names. Declarations live in memory per process.
 *
 * Names follow `<module-key>.<resource>.<ability>[.<scope>]`: lower case,
 * dot-separated, snake_case parts; the module key may also be
 * `ext-<client-slug>`; the scope (own, team, all) is added by the registry to
 * scoped declarations and is never part of a declared name.
 */
final class PermissionRegistry
{
    /**
     * A module key: snake_case, or `ext-<client-slug>` for client extensions (ADR-0006).
     */
    private const string MODULE_PATTERN = '(?:[a-z][a-z0-9]*(?:_[a-z0-9]+)*|ext-[a-z0-9]+(?:-[a-z0-9]+)*)';

    /**
     * A snake_case resource or ability.
     */
    private const string PART_PATTERN = '[a-z][a-z0-9]*(?:_[a-z0-9]+)*';

    /**
     * Declarations keyed by declared name.
     *
     * @var array<string, PermissionDefinition>
     */
    private array $definitions = [];

    /**
     * Declarations keyed by every stored permission name they stand for.
     *
     * @var array<string, PermissionDefinition>
     */
    private array $byPermission = [];

    /**
     * Registers one or more declarations.
     *
     * @throws InvalidArgumentException when a declaration is malformed or already registered
     */
    public function register(PermissionDefinition ...$definitions): void
    {
        foreach ($definitions as $definition) {
            $this->assertValid($definition);

            $this->definitions[$definition->name] = $definition;

            foreach ($definition->names() as $name) {
                $this->byPermission[$name] = $definition;
            }
        }
    }

    /**
     * Every declaration, keyed by declared name, in registration order.
     *
     * @return array<string, PermissionDefinition>
     */
    public function all(): array
    {
        return $this->definitions;
    }

    /**
     * The declaration with this declared name (without a scope).
     */
    public function get(string $name): ?PermissionDefinition
    {
        return $this->definitions[$name] ?? null;
    }

    /**
     * Every stored permission name, scoped declarations expanded.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->byPermission);
    }

    /**
     * The names of the access-management permissions (DES-0003 amendment
     * 2026-12-14): only an active Owner grants or removes them, and a role
     * granting one is privileged. They are always unscoped.
     *
     * @return list<string>
     */
    public function accessManagementNames(): array
    {
        return array_keys(array_filter(
            $this->definitions,
            fn (PermissionDefinition $definition): bool => $definition->managesAccess,
        ));
    }

    /**
     * Whether the stored permission name (with its scope, if scoped) is registered.
     */
    public function has(string $permission): bool
    {
        return array_key_exists($permission, $this->byPermission);
    }

    /**
     * The declaration a stored permission name belongs to.
     */
    public function definitionOf(string $permission): ?PermissionDefinition
    {
        return $this->byPermission[$permission] ?? null;
    }

    /**
     * The module key of a registered permission name, for the disabled-module
     * check of the Platform gate (DES-0003 A1); null when not registered.
     */
    public function moduleOf(string $permission): ?string
    {
        return $this->definitionOf($permission)?->module();
    }

    /**
     * Whether a name has the permission naming form, with or without a scope.
     */
    public static function isValidName(string $permission): bool
    {
        return preg_match(self::namePattern(withScope: true), $permission) === 1;
    }

    /**
     * Whether a name can be declared: the naming form without a scope, and an
     * ability that is not itself a scope word.
     */
    public static function isDeclarableName(string $name): bool
    {
        if (preg_match(self::namePattern(withScope: false), $name) !== 1) {
            return false;
        }

        return VisibilityScope::tryFrom(explode('.', $name)[2]) === null;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function assertValid(PermissionDefinition $definition): void
    {
        $name = $definition->name;

        if (! self::isDeclarableName($name)) {
            throw new InvalidArgumentException(
                "Permission [{$name}] must be named `<module-key>.<resource>.<ability>` in lower-case snake_case, without a scope (ADR-0009 section 1)."
            );
        }

        if (array_key_exists($name, $this->definitions)) {
            throw new InvalidArgumentException("Permission [{$name}] is already registered.");
        }

        if (trim($definition->label) === '' || trim($definition->group) === '') {
            throw new InvalidArgumentException("Permission [{$name}] needs a label and a group.");
        }

        if ($definition->scoped && $definition->defaultRoles !== []) {
            throw new InvalidArgumentException("Scoped permission [{$name}] declares its default roles with a scope each (defaultScopes).");
        }

        if (! $definition->scoped && $definition->defaultScopes !== []) {
            throw new InvalidArgumentException("Permission [{$name}] is not scoped, so it cannot have default scopes.");
        }

        if ($definition->managesAccess && $definition->scoped) {
            throw new InvalidArgumentException("Access-management permission [{$name}] must not be scoped (DES-0003 D7).");
        }

        if ($definition->managesAccess && array_diff($definition->defaultRoles, [DefaultRole::Admin->value]) !== []) {
            throw new InvalidArgumentException("Access-management permission [{$name}] may name only the admin role as a default role (DES-0003 D7).");
        }

        foreach ([...$definition->defaultRoles, ...array_keys($definition->defaultScopes)] as $role) {
            if (preg_match('/^'.self::PART_PATTERN.'$/', $role) !== 1) {
                throw new InvalidArgumentException("Permission [{$name}] names an invalid default role key [{$role}].");
            }
        }
    }

    private static function namePattern(bool $withScope): string
    {
        $scope = $withScope
            ? '(?:\.(?:'.implode('|', array_column(VisibilityScope::cases(), 'value')).'))?'
            : '';

        return '/^'.self::MODULE_PATTERN.'\.'.self::PART_PATTERN.'\.'.self::PART_PATTERN.$scope.'$/';
    }
}
