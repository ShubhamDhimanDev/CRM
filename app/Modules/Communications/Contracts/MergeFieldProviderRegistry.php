<?php

namespace App\Modules\Communications\Contracts;

use App\Modules\Communications\Data\MergeField;
use App\Modules\Platform\Data\Money;
use DateTimeInterface;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * The merge fields of every module, by namespace. Bound as a singleton by
 * Communications; a module registers its provider classes from its service
 * provider's `boot()` with `callAfterResolving`.
 *
 * @phpstan-type MergeValue string|Money|DateTimeInterface|null
 */
final class MergeFieldProviderRegistry
{
    private const string NAME = '/^[a-z][a-z0-9_]*$/D';

    /**
     * @var array<string, class-string<MergeFieldProvider>>
     */
    private array $providers = [];

    /**
     * @param  class-string<MergeFieldProvider>  ...$classes
     *
     * @throws InvalidArgumentException when a class is no provider, or a name is malformed or taken
     */
    public function register(string ...$classes): void
    {
        foreach ($classes as $class) {
            if (! is_subclass_of($class, MergeFieldProvider::class)) {
                throw new InvalidArgumentException("[{$class}] does not implement ".MergeFieldProvider::class.'.');
            }

            $namespace = $class::namespace();
            $keys = Arr::pluck($class::fields(), 'key');

            if (preg_match(self::NAME, $namespace) !== 1 || isset($this->providers[$namespace])) {
                throw new InvalidArgumentException("Merge field namespace [{$namespace}] is not snake_case or already registered.");
            }

            if ($keys !== array_unique($keys) || preg_grep(self::NAME, $keys, PREG_GREP_INVERT) !== []) {
                throw new InvalidArgumentException("The merge fields of [{$namespace}] need unique snake_case keys.");
            }

            $this->providers[$namespace] = $class;
        }
    }

    /**
     * @throws InvalidArgumentException when no module registered the namespace
     */
    public function provider(string $namespace): MergeFieldProvider
    {
        return app($this->providers[$namespace] ?? throw new InvalidArgumentException("Merge field namespace [{$namespace}] is not registered."));
    }

    public function field(string $namespace, string $key): ?MergeField
    {
        return array_find($this->provider($namespace)::fields(), fn (MergeField $field): bool => $field->key === $key);
    }
}
