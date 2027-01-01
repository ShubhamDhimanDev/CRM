<?php

namespace App\Modules\Scheduling\Contracts;

use App\Modules\Scheduling\Data\MapPlace;
use App\Modules\Scheduling\Data\MapSetup;

/**
 * An outside map service: it finds addresses and draws the map in the browser
 * (DES-0041). Adapters are tagged with this contract.
 */
interface MapProvider
{
    /**
     * Whether an account is connected.
     */
    public function isAvailable(): bool;

    /**
     * Where the address is; null when the service does not know it.
     *
     * @param  string  $address  On one line
     * @param  string|null  $country  Where to look first, two capital letters
     *
     * @throws MapUnavailable
     */
    public function locate(string $address, ?string $country): ?MapPlace;

    /**
     * What the browser needs to draw the map; null when nothing is connected.
     */
    public function setup(): ?MapSetup;
}
