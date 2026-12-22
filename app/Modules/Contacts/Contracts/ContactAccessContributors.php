<?php

namespace App\Modules\Contacts\Contracts;

use InvalidArgumentException;

/**
 * The registered contact access contributors (K5). Bound as a singleton by
 * Contacts; other modules register their class from their service
 * provider's `boot()` with `callAfterResolving`. Implementations are
 * resolved from the container when asked for.
 */
final class ContactAccessContributors
{
    /**
     * @var array<class-string<ContactAccessContributor>, true>
     */
    private array $classes = [];

    /**
     * @param  class-string<ContactAccessContributor>  $class
     */
    public function register(string $class): void
    {
        if (! is_subclass_of($class, ContactAccessContributor::class)) {
            throw new InvalidArgumentException("[{$class}] does not implement ".ContactAccessContributor::class.'.');
        }

        $this->classes[$class] = true;
    }

    /**
     * @return list<ContactAccessContributor>
     */
    public function all(): array
    {
        return array_map(fn (string $class): ContactAccessContributor => app($class), array_keys($this->classes));
    }
}
