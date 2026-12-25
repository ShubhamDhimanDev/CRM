<?php

namespace App\Modules\Platform\Contracts;

use InvalidArgumentException;

/**
 * The PDF documents of every module (DES-0009 "PDF documents"). Bound as a
 * singleton by Platform; a module registers its builder classes from its
 * service provider's `boot()` with `callAfterResolving`.
 */
final class DocumentRegistry
{
    /**
     * @var array<string, class-string<DocumentBuilder>>
     */
    private array $builders = [];

    /**
     * @param  class-string<DocumentBuilder>  ...$classes
     *
     * @throws InvalidArgumentException when a class is no builder, or its key is malformed or taken
     */
    public function register(string ...$classes): void
    {
        foreach ($classes as $class) {
            if (! is_subclass_of($class, DocumentBuilder::class)) {
                throw new InvalidArgumentException("[{$class}] does not implement ".DocumentBuilder::class.'.');
            }

            $key = $class::key();

            if (preg_match('/^[a-z][a-z0-9_-]*\.[a-z][a-z0-9_]*$/D', $key) !== 1) {
                throw new InvalidArgumentException("Document key [{$key}] must look like <module-key>.<document>.");
            }

            if (isset($this->builders[$key])) {
                throw new InvalidArgumentException("Document [{$key}] is already registered.");
            }

            $this->builders[$key] = $class;
        }
    }

    /**
     * @throws InvalidArgumentException when no module registered the key
     */
    public function builder(string $key): DocumentBuilder
    {
        return app($this->builders[$key] ?? throw new InvalidArgumentException("Document [{$key}] is not registered."));
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->builders);
    }
}
