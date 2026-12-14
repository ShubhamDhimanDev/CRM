<?php

namespace App\Modules\Platform\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A settings group was saved with at least one changed value; dispatched
 * after commit by `Actions\UpdateSettings` (DES-0002). Carries ids only, so
 * queued listeners never serialise settings values (P10).
 */
final readonly class SettingsUpdated
{
    use Dispatchable;

    /**
     * @param  string  $group  The group key, for example `platform.brand`
     * @param  list<string>  $changedKeys  The keys whose values changed
     * @param  int|null  $actorId  The user who made the change; null for the system (`crm:upgrade`, packs)
     * @param  int|null  $auditLogId  The `platform.setting.updated` audit entry holding the before and after values
     */
    public function __construct(
        public string $group,
        public array $changedKeys,
        public ?int $actorId = null,
        public ?int $auditLogId = null,
    ) {}
}
