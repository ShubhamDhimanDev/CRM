<?php

namespace App\Modules\Platform\Contracts;

use App\Models\User;
use InvalidArgumentException;

/**
 * The importers of every module (DES-0007 "Importers", #14). Bound as a
 * singleton by Platform; a module registers its importer class from its
 * service provider's `boot()` with `callAfterResolving`. Classes are
 * resolved when used, so they may read settings.
 */
final class ImporterRegistry
{
    /**
     * @var array<class-string<Importer>, true>
     */
    private array $classes = [];

    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * @param  class-string<Importer>  $class
     */
    public function register(string $class): void
    {
        if (! is_subclass_of($class, Importer::class)) {
            throw new InvalidArgumentException("[{$class}] does not implement ".Importer::class.'.');
        }

        $this->classes[$class] = true;
    }

    /**
     * The importer with this key, when its module is enabled.
     */
    public function get(string $key): ?Importer
    {
        return array_find($this->enabled(), fn (Importer $importer): bool => $importer->key() === $key);
    }

    /**
     * The importer with this key, when the user may use it.
     */
    public function getFor(User $user, string $key): ?Importer
    {
        return array_find($this->forUser($user), fn (Importer $importer): bool => $importer->key() === $key);
    }

    /**
     * The importers the user may use, in registration order.
     *
     * @return list<Importer>
     */
    public function forUser(User $user): array
    {
        return array_values(array_filter($this->enabled(), fn (Importer $importer): bool => $user->can($importer->permission())));
    }

    /**
     * The importer the user may use for records with this morph alias, for
     * the import button of their list.
     */
    public function getForRecords(User $user, string $recordType): ?Importer
    {
        return array_find($this->forUser($user), fn (Importer $importer): bool => $importer->recordType() === $recordType);
    }

    /**
     * @return list<Importer>
     */
    private function enabled(): array
    {
        $importers = array_map(fn (string $class): Importer => app($class), array_keys($this->classes));

        return array_values(array_filter($importers, fn (Importer $importer): bool => $this->modules->isEnabled($importer->module())));
    }
}
