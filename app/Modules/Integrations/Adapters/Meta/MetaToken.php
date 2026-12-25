<?php

namespace App\Modules\Integrations\Adapters\Meta;

use Carbon\CarbonImmutable;

/**
 * What Meta says about a token (`debug_token`), without the token itself.
 */
final readonly class MetaToken
{
    /**
     * @param  CarbonImmutable|null  $expiresAt  Null when it does not expire
     * @param  CarbonImmutable|null  $dataAccessEndsAt  When Meta stops giving out data until the person signs in again; null when it does not
     * @param  list<string>  $permissions
     */
    private function __construct(
        public bool $isValid,
        public ?CarbonImmutable $expiresAt,
        public ?CarbonImmutable $dataAccessEndsAt,
        public array $permissions,
    ) {}

    public static function fromAnswer(mixed $data): self
    {
        $data = is_array($data) ? $data : [];
        $permissions = $data['scopes'] ?? [];

        return new self(
            ($data['is_valid'] ?? null) === true,
            self::moment($data['expires_at'] ?? null),
            self::moment($data['data_access_expires_at'] ?? null),
            is_array($permissions) ? array_values(array_filter($permissions, is_string(...))) : [],
        );
    }

    /**
     * @param  list<string>  $needed
     * @return list<string>
     */
    public function missing(array $needed): array
    {
        return array_values(array_diff($needed, $this->permissions));
    }

    /**
     * Meta writes 0 for never.
     */
    private static function moment(mixed $timestamp): ?CarbonImmutable
    {
        return is_int($timestamp) && $timestamp > 0 ? CarbonImmutable::createFromTimestamp($timestamp) : null;
    }
}
