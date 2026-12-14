<?php

namespace App\Modules\Platform\Data;

use App\Modules\Platform\Enums\VisibilityScope;

/**
 * One permission declared by a module (ADR-0009 section 1, DES-0003
 * "Permission registry"), registered with `Contracts\PermissionRegistry`.
 *
 * `name` is `<module-key>.<resource>.<ability>` without a scope. A scoped
 * declaration stands for three stored permissions, one per `VisibilityScope`
 * (`<name>.own`, `<name>.team`, `<name>.all`). The registry validates the name.
 *
 * Default grants are applied by `Actions\SyncPermissions` only when the
 * permission or the role is first created; an admin's later changes are kept.
 *
 * An access-management declaration (`managesAccess`) must be unscoped and may
 * name only `admin` as a default role (D7).
 */
final readonly class PermissionDefinition
{
    /**
     * @param  string  $name  `<module-key>.<resource>.<ability>`, for example `pipelines.deal.mark_won`
     * @param  string  $label  Shown in the permission matrix, for example "Mark deals won"
     * @param  string  $description  One sentence explaining what the permission allows
     * @param  string  $group  The matrix row group (normally the resource), for example "Deals"
     * @param  bool  $scoped  Whether the ability is granted per scope (own, team, all)
     * @param  list<string>  $defaultRoles  Role keys granted an unscoped permission by default
     * @param  array<string, VisibilityScope>  $defaultScopes  Role keys and the scope they get of a scoped permission by default
     * @param  bool  $managesAccess  Whether the permission decides who holds what or sees which team's records (DES-0003 amendment 2026-12-14, D2): only an active Owner grants or removes it, and a role granting it is privileged
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $description,
        public string $group,
        public bool $scoped = false,
        public array $defaultRoles = [],
        public array $defaultScopes = [],
        public bool $managesAccess = false,
    ) {}

    /**
     * The module key, the first part of the name.
     */
    public function module(): string
    {
        return explode('.', $this->name)[0];
    }

    /**
     * The resource, the second part of the name.
     */
    public function resource(): string
    {
        return explode('.', $this->name)[1] ?? '';
    }

    /**
     * The ability, the third part of the name.
     */
    public function ability(): string
    {
        return explode('.', $this->name)[2] ?? '';
    }

    /**
     * The stored permission name for a scope of a scoped ability.
     */
    public function nameFor(VisibilityScope $scope): string
    {
        return $this->name.'.'.$scope->value;
    }

    /**
     * Every stored permission name this declaration stands for.
     *
     * @return list<string>
     */
    public function names(): array
    {
        if (! $this->scoped) {
            return [$this->name];
        }

        return array_map($this->nameFor(...), VisibilityScope::cases());
    }

    /**
     * The stored permission names each role gets by default, keyed by role key.
     *
     * @return array<string, string>
     */
    public function defaultGrants(): array
    {
        if ($this->scoped) {
            return array_map($this->nameFor(...), $this->defaultScopes);
        }

        return array_fill_keys($this->defaultRoles, $this->name);
    }
}
