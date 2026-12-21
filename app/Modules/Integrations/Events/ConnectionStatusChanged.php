<?php

namespace App\Modules\Integrations\Events;

use App\Modules\Integrations\Enums\ConnectionStatus;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A connection's health changed (DES-0001 "Events", DES-0004 "Health"), for
 * example `active` -> `error` after a failed check. Dispatched after commit
 * by `Actions\CheckConnection`; carries ids only. Alerts to connection
 * managers listen to it (added with the alert notification type).
 */
final readonly class ConnectionStatusChanged
{
    use Dispatchable;

    public function __construct(
        public int $connectionId,
        public string $provider,
        public ConnectionStatus $from,
        public ConnectionStatus $to,
    ) {}
}
