<?php

namespace App\Modules\Contacts\Contracts;

use InvalidArgumentException;

/**
 * The registered contact import extensions. Bound as a singleton by
 * Contacts; other modules register their class from their service
 * provider's `boot()` with `callAfterResolving`. Implementations are
 * resolved from the container when asked for.
 */
final class ContactImportExtensions
{
    /**
     * @var array<class-string<ContactImportExtension>, true>
     */
    private array $classes = [];

    /**
     * @param  class-string<ContactImportExtension>  $class
     */
    public function register(string $class): void
    {
        if (! is_subclass_of($class, ContactImportExtension::class)) {
            throw new InvalidArgumentException("[{$class}] does not implement ".ContactImportExtension::class.'.');
        }

        $this->classes[$class] = true;
    }

    /**
     * @return list<ContactImportExtension>
     */
    public function all(): array
    {
        return array_map(fn (string $class): ContactImportExtension => app($class), array_keys($this->classes));
    }
}
