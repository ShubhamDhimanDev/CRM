<?php

namespace App\Modules\Platform\Contracts;

use App\Modules\Platform\Data\SequenceDefinition;
use App\Modules\Platform\Data\SequencePattern;
use InvalidArgumentException;

/**
 * The document numbers every module declares (DES-0009 "Numbering"). Bound
 * as a singleton by Platform; a module registers its sequences from its
 * service provider's `boot()` with `callAfterResolving`, and takes numbers
 * with `Actions\NextNumber`.
 */
final class NumberSequenceRegistry
{
    private const int KEY_MAX = 64;

    /**
     * @var array<string, SequenceDefinition>
     */
    private array $definitions = [];

    /**
     * @throws InvalidArgumentException when a key is malformed or taken, or a default pattern does not work
     */
    public function register(SequenceDefinition ...$definitions): void
    {
        foreach ($definitions as $definition) {
            if (preg_match('/^[a-z][a-z0-9_-]*\.[a-z][a-z0-9_]*$/D', $definition->key) !== 1 || strlen($definition->key) > self::KEY_MAX) {
                throw new InvalidArgumentException("Number sequence key [{$definition->key}] must look like <module-key>.<document>.");
            }

            if ($this->has($definition->key)) {
                throw new InvalidArgumentException("Number sequence [{$definition->key}] is already registered.");
            }

            if (! SequencePattern::of($definition->pattern)->fits($definition->resetPeriod)) {
                throw new InvalidArgumentException("The pattern of number sequence [{$definition->key}] does not name the period it starts again in.");
            }

            $this->definitions[$definition->key] = $definition;
        }
    }

    public function has(string $key): bool
    {
        return isset($this->definitions[$key]);
    }

    /**
     * @throws InvalidArgumentException when no module registered the key
     */
    public function get(string $key): SequenceDefinition
    {
        return $this->definitions[$key] ?? throw new InvalidArgumentException("Number sequence [{$key}] is not registered.");
    }

    /**
     * Every declared sequence, in registration order.
     *
     * @return list<SequenceDefinition>
     */
    public function all(): array
    {
        return array_values($this->definitions);
    }
}
