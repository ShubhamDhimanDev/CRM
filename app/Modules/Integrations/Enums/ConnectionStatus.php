<?php

namespace App\Modules\Integrations\Enums;

/**
 * The state of an integration connection (DES-0004 "Database schema").
 */
enum ConnectionStatus: string
{
    /**
     * New or changed, waiting for its check.
     */
    case Pending = 'pending';

    /**
     * Working: the last check (or the connect itself) succeeded.
     */
    case Active = 'active';

    /**
     * The last check or call failed; the connection is kept and checked again.
     */
    case Error = 'error';

    /**
     * The provider refused the credentials for good; it must be reconnected.
     */
    case Revoked = 'revoked';

    /**
     * Disconnected by an administrator; its credentials are gone.
     */
    case Disconnected = 'disconnected';

    /**
     * The status shown to administrators.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Checking',
            self::Active => 'Connected',
            self::Error => 'Error',
            self::Revoked => 'Revoked',
            self::Disconnected => 'Disconnected',
        };
    }

    /**
     * Whether a connection in this status still holds credentials and is
     * checked by the health checks.
     */
    public function isCheckable(): bool
    {
        return in_array($this, [self::Pending, self::Active, self::Error], true);
    }

    /**
     * Whether a connection in this status counts as the provider's connection
     * (only one per provider install-wide, DES-0004 "Database schema").
     */
    public function isOpen(): bool
    {
        return $this !== self::Disconnected;
    }
}
