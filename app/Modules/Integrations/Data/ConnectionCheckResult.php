<?php

namespace App\Modules\Integrations\Data;

/**
 * The outcome of a connection health check (DES-0004 "Health").
 *
 * The message is shown to administrators and stored in `last_error`, so a
 * checker reduces provider errors to a status and an error code: never a
 * response body, a header or a credential. `CheckConnection` still strips
 * any credential value it finds and cuts the message to 500 characters.
 */
final readonly class ConnectionCheckResult
{
    private function __construct(
        public bool $successful,
        public ?string $message = null,
        public bool $revoked = false,
    ) {}

    public static function passed(): self
    {
        return new self(true);
    }

    /**
     * @param  string  $message  Sanitised reason, for example "HTTP 401 (invalid_api_key)"
     * @param  bool  $revoked  Whether the provider refused the credentials for good, so retrying cannot help
     */
    public static function failed(string $message, bool $revoked = false): self
    {
        return new self(false, $message, $revoked);
    }
}
