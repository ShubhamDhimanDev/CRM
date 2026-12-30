<?php

namespace App\Modules\Leads\Contracts;

use App\Modules\Leads\Data\AdConversion;

/**
 * An ad platform that learns which of its ads bring in customers (DES-0036,
 * #10). Integrations has the adapters. Nothing reaches one unless an
 * administrator switched conversion events on (`leads.conversions`).
 */
interface AdConversions
{
    public function key(): string;

    public function label(): string;

    /**
     * Whether an account is connected and works.
     */
    public function isAvailable(): bool;

    /**
     * Whether the deal came from one of its ads. Nothing is sent about any
     * other customer.
     */
    public function accepts(AdConversion $conversion): bool;

    /**
     * @throws AdConversionFailed
     */
    public function send(AdConversion $conversion): void;
}
