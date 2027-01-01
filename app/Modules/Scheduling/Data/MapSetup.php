<?php

namespace App\Modules\Scheduling\Data;

/**
 * What the browser needs to draw the map (DES-0041). All of it is public: it
 * reaches everybody who opens the page.
 */
final readonly class MapSetup
{
    /**
     * @param  string  $browserKey  A key that only works on the address of this CRM
     * @param  array<string, list<string>>  $pageSources  Addresses the page may load from, by directive of the Content-Security-Policy
     */
    public function __construct(
        public string $browserKey,
        public string $mapId,
        public array $pageSources,
    ) {}
}
