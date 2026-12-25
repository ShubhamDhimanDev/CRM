<?php

namespace App\Modules\Leads\Queries;

use App\Modules\Leads\Contracts\AdLeadSource;
use Illuminate\Contracts\Container\Container;

/**
 * The connected ad platforms with lead forms (#8).
 */
class AdPlatforms
{
    public function __construct(private readonly Container $container) {}

    /**
     * @return list<AdLeadSource>
     */
    public function available(): array
    {
        $platforms = [];

        foreach ($this->container->tagged(AdLeadSource::class) as $platform) {
            if ($platform instanceof AdLeadSource && $platform->isAvailable()) {
                $platforms[] = $platform;
            }
        }

        return $platforms;
    }
}
