<?php

namespace App\Modules\Pipelines\Contracts;

use InvalidArgumentException;

/**
 * The registered deal deletion guards. Bound as a singleton by Pipelines;
 * other modules register their class from their service provider's
 * `boot()` with `callAfterResolving`. Guards are resolved from the
 * container when asked for.
 */
final class DealDeletionGuards
{
    /**
     * @var array<class-string<DealDeletionGuard>, true>
     */
    private array $classes = [];

    /**
     * @param  class-string<DealDeletionGuard>  $class
     */
    public function register(string $class): void
    {
        if (! is_subclass_of($class, DealDeletionGuard::class)) {
            throw new InvalidArgumentException("[{$class}] does not implement ".DealDeletionGuard::class.'.');
        }

        $this->classes[$class] = true;
    }

    /**
     * @return list<DealDeletionGuard>
     */
    public function all(): array
    {
        return array_map(fn (string $class): DealDeletionGuard => app($class), array_keys($this->classes));
    }
}
