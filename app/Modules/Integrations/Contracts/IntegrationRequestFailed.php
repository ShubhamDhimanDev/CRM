<?php

namespace App\Modules\Integrations\Contracts;

use RuntimeException;

/**
 * A call to a provider failed (DES-0004 I5 "Errors"). The message holds the
 * provider's name and the HTTP status only, never the address, the request
 * or the reply, and no previous exception is attached: this ends up in logs,
 * in `failed_jobs` and on the connections page.
 */
final class IntegrationRequestFailed extends RuntimeException
{
    /**
     * @param  int|null  $status  The HTTP status; null when there was no answer
     * @param  int|null  $retryAfter  Seconds the provider asked to wait
     */
    private function __construct(
        string $message,
        public readonly string $provider,
        public readonly ?int $status = null,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public static function answered(string $provider, string $label, int $status, ?int $retryAfter = null): self
    {
        return new self(__(':provider answered with HTTP :status.', ['provider' => $label, 'status' => (string) $status]), $provider, $status, $retryAfter);
    }

    public static function unreachable(string $provider, string $label): self
    {
        return new self(__(':provider could not be reached.', ['provider' => $label]), $provider);
    }

    /**
     * Whether the provider refused the keys.
     */
    public function isUnauthorized(): bool
    {
        return $this->status === 401;
    }

    /**
     * Whether the provider itself is in trouble or unreachable, so the same
     * call may work later. Any other status is about this one call.
     */
    public function isOutage(): bool
    {
        return $this->status === null || $this->status === 429 || $this->status >= 500;
    }
}
