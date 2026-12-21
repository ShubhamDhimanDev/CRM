<?php

namespace Tests\Feature\Modules\Integrations\Fixtures;

/**
 * Stands in for a consumer module's capability contract (for example
 * `PaymentGateway`): what every contract has (DES-0004 "Contracts and
 * adapters") plus one call.
 */
interface FakeCapability
{
    public function key(): string;

    public function label(): string;

    public function isAvailable(): bool;

    /**
     * One provider call made with the connection's secret.
     */
    public function ping(): string;
}
