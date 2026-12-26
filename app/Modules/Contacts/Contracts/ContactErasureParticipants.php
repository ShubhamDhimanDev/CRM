<?php

namespace App\Modules\Contacts\Contracts;

use InvalidArgumentException;

/**
 * The registered contact erasure participants (DES-0013). Bound as a
 * singleton by Contacts; other modules register their class from their
 * service provider's `boot()` with `callAfterResolving`. They take part
 * whether or not their module is switched on.
 */
final class ContactErasureParticipants
{
    /**
     * @var array<class-string<ContactErasureParticipant>, true>
     */
    private array $classes = [];

    /**
     * @param  class-string<ContactErasureParticipant>  $class
     */
    public function register(string $class): void
    {
        if (! is_subclass_of($class, ContactErasureParticipant::class)) {
            throw new InvalidArgumentException("[{$class}] does not implement ".ContactErasureParticipant::class.'.');
        }

        $this->classes[$class] = true;
    }

    /**
     * @return list<ContactErasureParticipant>
     */
    public function all(): array
    {
        return array_map(fn (string $class): ContactErasureParticipant => app($class), array_keys($this->classes));
    }
}
