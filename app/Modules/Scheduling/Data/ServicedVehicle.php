<?php

namespace App\Modules\Scheduling\Data;

use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Scheduling\Models\ServiceReminder;

/**
 * What a job was done on (DES-0028): an asset of the customer's company, or
 * what the deal says about it. With neither, it is not known.
 */
final readonly class ServicedVehicle
{
    /**
     * The width of `service_reminders.vehicle_key`.
     */
    private const int KEY_MAX = 100;

    /**
     * @param  string|null  $key  Tells it apart from others of the same contact; null when that is not known
     * @param  string|null  $label  How the customer is told about it
     */
    public function __construct(
        public ?CompanyAsset $asset = null,
        public ?string $key = null,
        public ?string $label = null,
    ) {}

    /**
     * Letter case, spaces and hyphens do not count: "abc-123" is "ABC 123".
     */
    public static function keyOf(?string $identifier): ?string
    {
        $key = mb_strtoupper((string) preg_replace('/[\s\-.]+/u', '', (string) $identifier));

        return $key === '' ? null : mb_substr($key, 0, self::KEY_MAX);
    }

    /**
     * Whether the reminder is about it. Of a contact's own things, one that
     * is not known may be any of them.
     */
    public function isOf(ServiceReminder $reminder): bool
    {
        if ($this->asset !== null || $reminder->company_asset_id !== null) {
            return $this->asset?->id === $reminder->company_asset_id;
        }

        return $reminder->vehicle_key === null || $reminder->vehicle_key === $this->key;
    }

    public function isUnknown(): bool
    {
        return $this->asset === null && $this->key === null;
    }
}
