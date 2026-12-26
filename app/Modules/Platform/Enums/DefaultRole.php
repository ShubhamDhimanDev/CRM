<?php

namespace App\Modules\Platform\Enums;

use App\Models\User;

/**
 * The six default role templates (ADR-0009 section 2, DES-0003 "Roles").
 *
 * The value is the role key stored in `roles.name`. `Actions\SyncPermissions`
 * creates any template that is missing; labels and descriptions are only the
 * starting values, which packs and the Owner may change. The exact grants come
 * from each module's permission declarations.
 */
enum DefaultRole: string
{
    case Owner = 'owner';

    case Admin = 'admin';

    case Manager = 'manager';

    case Agent = 'agent';

    case FieldTechnician = 'field_technician';

    case Accounts = 'accounts';

    /**
     * The starting display name.
     */
    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Admin => 'Admin',
            self::Manager => 'Manager',
            self::Agent => 'Agent',
            self::FieldTechnician => 'Field technician',
            self::Accounts => 'Accounts',
        };
    }

    /**
     * The starting description shown in the roles admin.
     */
    public function description(): string
    {
        return match ($this) {
            self::Owner => 'Everything, including billing settings and role management.',
            self::Admin => 'The admin panel (settings, modules, users, teams, roles) and all records.',
            self::Manager => 'All records of their teams, reports and reassignment.',
            self::Agent => 'Their own records; can create records.',
            self::FieldTechnician => 'Their own assigned jobs and bookings; no finance.',
            self::Accounts => 'Finance records and reports; read-only on deals and contacts.',
        };
    }

    /**
     * System roles cannot be deleted or renamed by key (DES-0003 "Roles").
     */
    public function isSystem(): bool
    {
        return $this === self::Owner || $this === self::Admin;
    }

    /**
     * Whether its users must sign in with a second factor to begin with
     * (user decision 2026-12-26, TASK-0141). An Owner can change it per role.
     */
    public function requiresTwoFactor(): bool
    {
        return $this === self::Owner || $this === self::Admin;
    }

    /**
     * Whether the user holds the Owner role and is not deactivated. The Owner
     * passes every authorization check (DES-0003 A1).
     *
     * Reads the loaded model and spatie's cached roles, so it suits per-request
     * gate checks. Access Actions decide on fresh database reads through
     * `Policies\AccessRules` instead (DES-0003 amendment 2026-12-14, D8).
     */
    public static function isActiveOwner(User $user): bool
    {
        return $user->deactivated_at === null && $user->hasRole(self::Owner->value);
    }
}
