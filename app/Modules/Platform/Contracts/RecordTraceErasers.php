<?php

namespace App\Modules\Platform\Contracts;

use InvalidArgumentException;

/**
 * The registered record trace erasers (DES-0013). Bound as a singleton by
 * Platform; modules register their class from their service provider's
 * `boot()` with `callAfterResolving`. They run whether or not their module is
 * switched on, because its data is still there.
 */
final class RecordTraceErasers
{
    /**
     * @var array<class-string<RecordTraceEraser>, true>
     */
    private array $classes = [];

    /**
     * @param  class-string<RecordTraceEraser>  $class
     */
    public function register(string $class): void
    {
        if (! is_subclass_of($class, RecordTraceEraser::class)) {
            throw new InvalidArgumentException("[{$class}] does not implement ".RecordTraceEraser::class.'.');
        }

        $this->classes[$class] = true;
    }

    /**
     * @return list<RecordTraceEraser>
     */
    public function all(): array
    {
        return array_map(fn (string $class): RecordTraceEraser => app($class), array_keys($this->classes));
    }
}
