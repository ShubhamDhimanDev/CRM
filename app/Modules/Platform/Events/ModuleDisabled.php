<?php

namespace App\Modules\Platform\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A module was switched off for the install; dispatched after commit by
 * `Actions\SetModuleEnabled` (DES-0002 "Modules page"). Carries ids only.
 */
final readonly class ModuleDisabled
{
    use Dispatchable;

    /**
     * @param  string  $module  The module key, for example `quotes`
     * @param  int|null  $actorId  The user who made the change; null for the system (`crm:install`, packs)
     */
    public function __construct(
        public string $module,
        public ?int $actorId = null,
    ) {}
}
