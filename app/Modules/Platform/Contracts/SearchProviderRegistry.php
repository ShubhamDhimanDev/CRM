<?php

namespace App\Modules\Platform\Contracts;

use App\Models\User;
use InvalidArgumentException;

/**
 * The searches modules add to the quick search (DES-0007 K11). Bound as a
 * singleton by Platform; a module registers its provider class from its
 * service provider's `boot()` with `callAfterResolving`. Classes are
 * resolved when used, so they may read settings.
 */
final class SearchProviderRegistry
{
    /**
     * The results each provider returns to the top bar.
     */
    public const int RESULTS = 5;

    /**
     * @var array<class-string<SearchProvider>, true>
     */
    private array $classes = [];

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly RecordVisibility $visibility,
    ) {}

    /**
     * @param  class-string<SearchProvider>  $class
     */
    public function register(string $class): void
    {
        if (! is_subclass_of($class, SearchProvider::class)) {
            throw new InvalidArgumentException("[{$class}] does not implement ".SearchProvider::class.'.');
        }

        $this->classes[$class] = true;
    }

    /**
     * The providers of enabled modules the user has the permission for, in
     * registration order.
     *
     * @return list<SearchProvider>
     */
    public function forUser(User $user): array
    {
        $providers = array_map(fn (string $class): SearchProvider => app($class), array_keys($this->classes));

        return array_values(array_filter(
            $providers,
            fn (SearchProvider $provider): bool => $this->modules->isEnabled($provider->module())
                && $this->visibility->permits($user, $provider->permission()),
        ));
    }
}
