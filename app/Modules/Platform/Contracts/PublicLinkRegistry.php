<?php

namespace App\Modules\Platform\Contracts;

use InvalidArgumentException;

/**
 * What public links can open, by purpose (DES-0009 "Public links"). Bound as
 * a singleton by Platform; a module registers its handler classes from its
 * service provider's `boot()` with `callAfterResolving`.
 */
final class PublicLinkRegistry
{
    /**
     * The length of `public_links.purpose`.
     */
    private const int PURPOSE_MAX = 50;

    /**
     * @var array<string, class-string<PublicLinkHandler>>
     */
    private array $handlers = [];

    /**
     * @param  class-string<PublicLinkHandler>  ...$classes
     *
     * @throws InvalidArgumentException when a class is no handler, or its purpose is malformed or taken
     */
    public function register(string ...$classes): void
    {
        foreach ($classes as $class) {
            if (! is_subclass_of($class, PublicLinkHandler::class)) {
                throw new InvalidArgumentException("[{$class}] does not implement ".PublicLinkHandler::class.'.');
            }

            $purpose = $class::purpose();

            if (preg_match('/^[a-z][a-z0-9_-]*\.[a-z][a-z0-9_]*$/D', $purpose) !== 1 || strlen($purpose) > self::PURPOSE_MAX) {
                throw new InvalidArgumentException("Public link purpose [{$purpose}] must look like <module-key>.<name>, at most ".self::PURPOSE_MAX.' characters.');
            }

            if (isset($this->handlers[$purpose])) {
                throw new InvalidArgumentException("Public link purpose [{$purpose}] is already registered.");
            }

            $this->handlers[$purpose] = $class;
        }
    }

    public function has(string $purpose): bool
    {
        return isset($this->handlers[$purpose]);
    }

    /**
     * @throws InvalidArgumentException when no module registered the purpose
     */
    public function handler(string $purpose): PublicLinkHandler
    {
        return app($this->handlers[$purpose] ?? throw new InvalidArgumentException("Public link purpose [{$purpose}] is not registered."));
    }
}
