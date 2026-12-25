<?php

namespace App\Modules\Contacts\Contracts;

use InvalidArgumentException;

/**
 * The registered contact merge participants. Bound as a singleton by
 * Contacts; other modules register their class from their service
 * provider's `boot()` with `callAfterResolving`. Implementations are
 * resolved from the container when asked for.
 */
final class ContactMergeParticipants
{
    /**
     * @var array<class-string<ContactMergeParticipant>, true>
     */
    private array $classes = [];

    /**
     * @param  class-string<ContactMergeParticipant>  $class
     */
    public function register(string $class): void
    {
        if (! is_subclass_of($class, ContactMergeParticipant::class)) {
            throw new InvalidArgumentException("[{$class}] does not implement ".ContactMergeParticipant::class.'.');
        }

        $this->classes[$class] = true;
    }

    /**
     * @return list<ContactMergeParticipant>
     */
    public function all(): array
    {
        return array_map(fn (string $class): ContactMergeParticipant => app($class), array_keys($this->classes));
    }
}
