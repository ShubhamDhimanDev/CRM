<?php

namespace App\Modules\Integrations\Data;

use App\Modules\Integrations\Models\IntegrationConnection;

/**
 * One event in what a provider sent; becomes one `WebhookCall`.
 */
final readonly class WebhookEvent
{
    /**
     * @param  string  $id  The provider's id of the event, the same on every delivery of it; empty when the provider has none, then a hash of the payload is used
     * @param  string|null  $type  For example `checkout.session.completed`
     * @param  IntegrationConnection|null  $connection  The connection the event belongs to
     * @param  string|null  $payload  The part of the body that is this event; null for the whole body
     */
    public function __construct(
        public string $id,
        public ?string $type = null,
        public ?IntegrationConnection $connection = null,
        public ?string $payload = null,
    ) {}
}
