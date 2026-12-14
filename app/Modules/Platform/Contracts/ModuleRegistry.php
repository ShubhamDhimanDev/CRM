<?php

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Data\Settings\ModuleSettings;
use App\Modules\Platform\Enums\DependencyKind;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Every module of the install and whether it is switched on (DES-0002
 * "Registries", DES-0001 D6-D8, ADR-0009 section 5).
 *
 * Bound as a singleton by Platform. Each module (and extension) registers
 * its `ModuleDefinition` class from its service provider's `boot()`.
 * Definitions live in memory per process; the on/off states come from the
 * `platform.modules` settings group, read through the scoped settings
 * reader on every call, so a long-running worker sees a change at its next
 * job.
 *
 * Effective state: a core module is always enabled; an optional module uses
 * its stored state, else its `enabledByDefault()`; a key that is not
 * registered is never enabled.
 *
 * Dependency kinds (DES-0001 D6): only **hard** edges block switching. A
 * module cannot be disabled while an enabled module depends on it hard, and
 * cannot be enabled while one of its hard dependencies is disabled.
 * **Guarded** dependents check `isEnabled()` before each use and **event**
 * dependents only listen, so neither blocks a switch in either direction.
 */
final class ModuleRegistry
{
    /**
     * A module key: snake_case, or `ext-<client-slug>` for client extensions (ADR-0006).
     */
    private const string KEY_PATTERN = '/^(?:[a-z][a-z0-9]*(?:_[a-z0-9]+)*|ext-[a-z0-9]+(?:-[a-z0-9]+)*)$/';

    /**
     * Definitions keyed by module key, in registration order.
     *
     * @var array<string, class-string<ModuleDefinition>>
     */
    private array $definitions = [];

    /**
     * Module keys by root namespace (with trailing backslash), longest first.
     *
     * @var array<string, string>
     */
    private array $namespaces = [];

    /**
     * Resolved owners of classes, memoised per process.
     *
     * @var array<string, string|null>
     */
    private array $classOwners = [];

    public function __construct(private readonly Container $container) {}

    /**
     * Registers one or more module definitions.
     *
     * @param  class-string<ModuleDefinition>  ...$definitions
     *
     * @throws InvalidArgumentException when a definition is invalid or its key is already registered
     */
    public function register(string ...$definitions): void
    {
        foreach ($definitions as $definition) {
            if (! is_subclass_of($definition, ModuleDefinition::class)) {
                throw new InvalidArgumentException("Module definition [{$definition}] must implement ".ModuleDefinition::class.'.');
            }

            $key = $definition::key();

            if (preg_match(self::KEY_PATTERN, $key) !== 1) {
                throw new InvalidArgumentException("Module key [{$key}] must be lower-case snake_case or `ext-<client-slug>` (DES-0001 D1).");
            }

            if (array_key_exists($key, $this->definitions)) {
                throw new InvalidArgumentException("Module [{$key}] is already registered.");
            }

            $this->definitions[$key] = $definition;

            $namespace = substr($definition, 0, (int) strrpos($definition, '\\') + 1);

            if ($namespace !== '') {
                $this->namespaces[$namespace] = $key;
                uksort($this->namespaces, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
            }

            $this->classOwners = [];
        }
    }

    /**
     * Every definition keyed by module key, in registration order.
     *
     * @return array<string, class-string<ModuleDefinition>>
     */
    public function all(): array
    {
        return $this->definitions;
    }

    /**
     * The definition of a module, or null when the key is not registered.
     *
     * @return class-string<ModuleDefinition>|null
     */
    public function get(string $key): ?string
    {
        return $this->definitions[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->definitions);
    }

    public function isCore(string $key): bool
    {
        $definition = $this->get($key);

        return $definition !== null && $definition::isCore();
    }

    /**
     * Whether the module is switched on for the install right now.
     */
    public function isEnabled(string $key): bool
    {
        return $this->isEnabledIn($key, $this->storedStates());
    }

    /**
     * Whether the module would be on with the given stored states.
     *
     * @param  array<string, bool>  $states  Stored states by module key (`ModuleSettings::$states`)
     */
    public function isEnabledIn(string $key, array $states): bool
    {
        $definition = $this->get($key);

        if ($definition === null) {
            return false;
        }

        return $definition::isCore() || ($states[$key] ?? $definition::enabledByDefault());
    }

    /**
     * The keys of every enabled module, in registration order.
     *
     * @return list<string>
     */
    public function enabled(): array
    {
        $states = $this->storedStates();

        return array_values(array_filter(
            array_keys($this->definitions),
            fn (string $key): bool => $this->isEnabledIn($key, $states),
        ));
    }

    /**
     * The enabled modules that depend hard on this one, so must be switched
     * off first (DES-0001 D6).
     *
     * @param  array<string, bool>|null  $states  Stored states to check against; null for the current ones
     * @return list<string>
     */
    public function blockersForDisable(string $key, ?array $states = null): array
    {
        $states ??= $this->storedStates();
        $blockers = [];

        foreach ($this->definitions as $dependent => $definition) {
            if ($dependent !== $key
                && ($definition::dependencies()[$key] ?? null) === DependencyKind::Hard
                && $this->isEnabledIn($dependent, $states)) {
                $blockers[] = $dependent;
            }
        }

        return $blockers;
    }

    /**
     * The hard dependencies of this module that are disabled (or not
     * installed), so must be switched on first (DES-0001 D6).
     *
     * @param  array<string, bool>|null  $states  Stored states to check against; null for the current ones
     * @return list<string>
     */
    public function blockersForEnable(string $key, ?array $states = null): array
    {
        $definition = $this->get($key);

        if ($definition === null) {
            return [];
        }

        $states ??= $this->storedStates();
        $blockers = [];

        foreach ($definition::dependencies() as $dependency => $kind) {
            if ($kind === DependencyKind::Hard && ! $this->isEnabledIn($dependency, $states)) {
                $blockers[] = $dependency;
            }
        }

        return $blockers;
    }

    /**
     * Why a module cannot be switched to the given state, or null when it
     * can: an unknown module, a core module switched off, or a hard
     * dependency rule (DES-0002 "Modules page").
     *
     * @param  array<string, bool>|null  $states  Stored states to check against; null for the current ones
     */
    public function refusalFor(string $key, bool $enabled, ?array $states = null): ?string
    {
        if (! $this->has($key)) {
            return $this->message('There is no ":module" module.', ['module' => $key]);
        }

        if ($this->isCore($key)) {
            return $enabled ? null : $this->message('The :module module is part of the core and cannot be switched off.', ['module' => $this->label($key)]);
        }

        if ($enabled) {
            $blockers = $this->blockersForEnable($key, $states);

            return $blockers === [] ? null : $this->message('Switch on :modules first: :module needs them.', [
                'modules' => $this->labels($blockers),
                'module' => $this->label($key),
            ]);
        }

        $blockers = $this->blockersForDisable($key, $states);

        return $blockers === [] ? null : $this->message('Switch off :modules first: they need :module.', [
            'modules' => $this->labels($blockers),
            'module' => $this->label($key),
        ]);
    }

    /**
     * The module that owns a class or an object: the registered module whose
     * definition class shares the longest root namespace with it, for
     * example `App\Modules\Quotes\Models\Quote` -> `quotes`. Null for classes
     * outside every module (the shared kernel, the framework).
     *
     * @param  object|class-string  $class
     */
    public function moduleOfClass(object|string $class): ?string
    {
        $class = is_object($class) ? $class::class : ltrim($class, '\\');

        if (array_key_exists($class, $this->classOwners)) {
            return $this->classOwners[$class];
        }

        foreach ($this->namespaces as $namespace => $key) {
            if (str_starts_with($class, $namespace)) {
                return $this->classOwners[$class] = $key;
            }
        }

        return $this->classOwners[$class] = null;
    }

    /**
     * The display name of a module; the key when it is not registered.
     */
    public function label(string $key): string
    {
        $definition = $this->get($key);

        return $definition === null ? $key : $definition::label();
    }

    /**
     * The translated message; the untranslated text when the translation
     * files hold something other than a string under it.
     *
     * @param  array<string, string>  $replace
     */
    private function message(string $message, array $replace): string
    {
        $translated = __($message, $replace);

        return is_string($translated) ? $translated : strtr($message, array_combine(
            array_map(fn (string $key): string => ':'.$key, array_keys($replace)),
            $replace,
        ));
    }

    /**
     * @param  list<string>  $keys
     */
    private function labels(array $keys): string
    {
        return implode(', ', array_map($this->label(...), $keys));
    }

    /**
     * @return array<string, bool>
     */
    private function storedStates(): array
    {
        return $this->container->make(Settings::class)->get(ModuleSettings::class)->states;
    }
}
