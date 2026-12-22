<?php

namespace App\Modules\Contacts\Contracts;

use InvalidArgumentException;

/**
 * The registered contact deletion guards. Bound as a singleton by
 * Contacts; other modules register their class from their service
 * provider's `boot()` with `callAfterResolving`. Implementations are
 * resolved from the container when asked for.
 */
final class ContactDeletionGuards
{
    /**
     * @var array<class-string<ContactDeletionGuard>, true>
     */
    private array $classes = [];

    /**
     * @param  class-string<ContactDeletionGuard>  $class
     */
    public function register(string $class): void
    {
        if (! is_subclass_of($class, ContactDeletionGuard::class)) {
            throw new InvalidArgumentException("[{$class}] does not implement ".ContactDeletionGuard::class.'.');
        }

        $this->classes[$class] = true;
    }

    /**
     * @return list<ContactDeletionGuard>
     */
    public function all(): array
    {
        return array_map(fn (string $class): ContactDeletionGuard => app($class), array_keys($this->classes));
    }
}
