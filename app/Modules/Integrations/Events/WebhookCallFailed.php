<?php

namespace App\Modules\Integrations\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An inbound webhook could not be handled after its last try (DES-0004
 * "Inbound webhook pipeline", step 10). Dispatched by
 * `Jobs\ProcessWebhookCall`; carries ids only.
 */
final readonly class WebhookCallFailed
{
    use Dispatchable;

    public function __construct(
        public int $callId,
        public string $provider,
    ) {}
}
