<?php

namespace App\Modules\Scheduling\Data;

/**
 * Where an address is on the map (DES-0041).
 */
final readonly class MapPlace
{
    /**
     * @param  bool  $isExact  False when only the street, the town or a similar address was found
     */
    public function __construct(
        public float $latitude,
        public float $longitude,
        public bool $isExact,
    ) {}
}
