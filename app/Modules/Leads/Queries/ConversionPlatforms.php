<?php

namespace App\Modules\Leads\Queries;

use App\Modules\Leads\Contracts\AdConversions;
use Illuminate\Contracts\Container\Container;

/**
 * The ad platforms conversion events can go to now (DES-0004 I1).
 */
class ConversionPlatforms
{
    public function __construct(private readonly Container $container) {}

    /**
     * @return list<AdConversions>
     */
    public function available(): array
    {
        $platforms = [];

        foreach ($this->container->tagged(AdConversions::class) as $platform) {
            if ($platform instanceof AdConversions && $platform->isAvailable()) {
                $platforms[] = $platform;
            }
        }

        return $platforms;
    }

    public function find(string $key): ?AdConversions
    {
        return array_find($this->available(), fn (AdConversions $platform): bool => $platform->key() === $key);
    }
}
