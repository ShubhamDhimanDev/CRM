<?php

namespace App\Modules\Leads\Data;

/**
 * Whether the business serves the place a lead is about (#6).
 */
final readonly class ServiceAreaMatch
{
    public function __construct(
        public ?int $serviceAreaId = null,
        public bool $isOutOfArea = false,
    ) {}
}
