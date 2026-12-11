<?php

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Enums\DependencyKind;

/**
 * Declares a module (DES-0001 D8, DES-0002 "Registries").
 *
 * Each module has one implementation at its root,
 * `App\Modules\<Name>\<Name>Module`. All methods are static so the module
 * registry and the architecture tests can read a definition without
 * booting the application.
 */
interface ModuleDefinition
{
    /**
     * The module key: the lower-case module name, for example `platform`.
     */
    public static function key(): string;

    /**
     * The module name shown to administrators.
     */
    public static function label(): string;

    /**
     * One sentence describing what the module does.
     */
    public static function description(): string;

    /**
     * The Lucide icon name from the frontend icon map.
     */
    public static function icon(): string;

    /**
     * Whether the module is core (cannot be switched off).
     */
    public static function isCore(): bool;

    /**
     * Whether an optional module is enabled on a new install.
     */
    public static function enabledByDefault(): bool;

    /**
     * The modules this module depends on, keyed by module key.
     *
     * Where DES-0001 lists more than one kind for the same module
     * (for example "H, E"), declare the strongest kind: Hard covers events too.
     *
     * @return array<string, DependencyKind>
     */
    public static function dependencies(): array;
}
