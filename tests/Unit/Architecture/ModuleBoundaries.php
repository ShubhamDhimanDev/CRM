<?php

namespace Tests\Unit\Architecture;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Shared knowledge for the architecture tests (DES-0001 "Architecture-test rules").
 *
 * Modules are found on disk under app/Modules and described by their
 * `<Name>Module` definition class (DES-0001 D8), so a new module is covered
 * by every rule as soon as its folder and definition exist.
 */
final class ModuleBoundaries
{
    public const string MODULES_NAMESPACE = 'App\\Modules\\';

    public const string PLATFORM_KEY = 'platform';

    /**
     * Namespaces other modules may use (ADR-0005 section 5, DES-0001 D9).
     *
     * @var list<string>
     */
    public const array PUBLIC_NAMESPACES = [
        'Actions',
        'Contracts',
        'Data',
        'Enums',
        'Events',
        'Queries',
        'Models',
    ];

    /**
     * Namespaces used only inside their own module: ADR-0005 section 5,
     * plus `Console` and `Upgrades` (DES-0006 P10) and `Adapters` (DES-0004 I1).
     *
     * @var list<string>
     */
    public const array INTERNAL_NAMESPACES = [
        'Http',
        'Policies',
        'Listeners',
        'Jobs',
        'Notifications',
        'Database',
        'Providers',
        'Console',
        'Upgrades',
        'Adapters',
    ];

    /**
     * The starter code outside the modules (ADR-0005 section 1, DES-0001 rule 4).
     *
     * @var list<string>
     */
    public const array SHARED_KERNEL_NAMESPACES = [
        'App\\Models\\',
        'App\\Http\\',
        'App\\Actions\\',
        'App\\Concerns\\',
        'App\\Providers\\',
    ];

    /**
     * The function names that count as debug calls (DES-0001 rule 5).
     *
     * @var list<string>
     */
    public const array DEBUG_FUNCTIONS = ['dd', 'dump', 'ray'];

    public static function basePath(string $path = ''): string
    {
        $basePath = dirname(__DIR__, 3);

        return $path === '' ? $basePath : $basePath.DIRECTORY_SEPARATOR.$path;
    }

    /**
     * Folder names of every module under app/Modules.
     *
     * @return list<string>
     */
    public static function folders(): array
    {
        $folders = glob(self::basePath('app'.DIRECTORY_SEPARATOR.'Modules').DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [];

        return array_map(basename(...), $folders);
    }

    /**
     * The fully-qualified name of a module's definition class.
     */
    public static function definitionClass(string $folder): string
    {
        return self::MODULES_NAMESPACE.$folder.'\\'.$folder.'Module';
    }

    /**
     * Every module that has a valid definition class, keyed by module key.
     *
     * @return array<string, array{folder: string, core: bool, dependencies: array<string, DependencyKind>}>
     */
    public static function modules(): array
    {
        $modules = [];

        foreach (self::folders() as $folder) {
            $class = self::definitionClass($folder);

            if (! class_exists($class) || ! is_subclass_of($class, ModuleDefinition::class)) {
                continue;
            }

            $modules[$class::key()] = [
                'folder' => $folder,
                'core' => $class::isCore(),
                'dependencies' => $class::dependencies(),
            ];
        }

        return $modules;
    }

    /**
     * The root namespace of a module, with a trailing separator so that
     * `Leads` never matches `LeadsSomething`.
     */
    public static function namespaceOf(string $folder): string
    {
        return self::MODULES_NAMESPACE.$folder.'\\';
    }

    /**
     * The internal namespaces of a module.
     *
     * @return list<string>
     */
    public static function internalNamespacesOf(string $folder): array
    {
        return array_map(
            fn (string $namespace): string => self::namespaceOf($folder).$namespace.'\\',
            self::INTERNAL_NAMESPACES,
        );
    }

    /**
     * Every top-level namespace and root class of a module that is not in
     * the allowed list (for example everything but its public surface).
     *
     * @param  list<string>  $allowed
     * @return list<string>
     */
    public static function namespacesOutside(string $folder, array $allowed): array
    {
        $root = self::basePath('app'.DIRECTORY_SEPARATOR.'Modules'.DIRECTORY_SEPARATOR.$folder);
        $names = [];

        foreach (glob($root.DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [] as $directory) {
            $name = basename($directory);

            if (ctype_upper($name[0]) && ! in_array($name, $allowed, true)) {
                $names[] = self::namespaceOf($folder).$name.'\\';
            }
        }

        foreach (glob($root.DIRECTORY_SEPARATOR.'*.php') ?: [] as $file) {
            $names[] = self::namespaceOf($folder).basename($file, '.php');
        }

        return $names;
    }

    /**
     * Problems in a declared module graph (DES-0001 D6, D7 and rule 6).
     *
     * @param  array<string, array{core: bool, dependencies: array<string, DependencyKind>}>  $modules
     * @return list<string>
     */
    public static function graphViolations(array $modules): array
    {
        $violations = [];

        foreach ($modules as $key => $module) {
            foreach ($module['dependencies'] as $dependency => $kind) {
                if ($dependency === $key) {
                    $violations[] = "[{$key}] depends on itself.";

                    continue;
                }

                if (! array_key_exists($dependency, $modules)) {
                    $violations[] = "[{$key}] depends on unknown module [{$dependency}].";

                    continue;
                }

                if ($module['core'] && $kind === DependencyKind::Hard && ! $modules[$dependency]['core']) {
                    $violations[] = "Core module [{$key}] has a hard dependency on optional module [{$dependency}].";
                }
            }
        }

        foreach (self::cycles($modules) as $cycle) {
            $violations[] = 'Dependency cycle: '.implode(' -> ', $cycle).'.';
        }

        return $violations;
    }

    /**
     * Cycles in the graph of all dependency kinds together.
     *
     * @param  array<string, array{core: bool, dependencies: array<string, DependencyKind>}>  $modules
     * @return list<list<string>>
     */
    private static function cycles(array $modules): array
    {
        /** @var array<string, 'visiting'|'done'> $state */
        $state = [];
        $cycles = [];

        $visit = function (string $key, array $path) use (&$visit, &$state, &$cycles, $modules): void {
            $state[$key] = 'visiting';
            $path[] = $key;

            foreach (array_keys($modules[$key]['dependencies']) as $dependency) {
                if (! array_key_exists($dependency, $modules) || $dependency === $key) {
                    continue;
                }

                if (($state[$dependency] ?? null) === 'visiting') {
                    $cycles[] = [...array_slice($path, (int) array_search($dependency, $path, true)), $dependency];

                    continue;
                }

                if (! array_key_exists($dependency, $state)) {
                    $visit($dependency, $path);
                }
            }

            $state[$key] = 'done';
        };

        foreach (array_keys($modules) as $key) {
            if (! array_key_exists($key, $state)) {
                $visit($key, []);
            }
        }

        return $cycles;
    }
}
