<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Scheduling\Contracts\MapProvider;
use Illuminate\Contracts\Container\Container;

/**
 * The map service the client uses: the first one that is connected.
 */
class MapProviders
{
    public function __construct(private readonly Container $container) {}

    public function connected(): ?MapProvider
    {
        foreach ($this->container->tagged(MapProvider::class) as $provider) {
            if ($provider instanceof MapProvider && $provider->isAvailable()) {
                return $provider;
            }
        }

        return null;
    }
}
