<?php

namespace App\Modules\Platform\Data;

/**
 * What one run of `Actions\SyncPermissions` changed.
 */
final readonly class PermissionSyncResult
{
    /**
     * @param  list<string>  $createdPermissions  Permission names created by this run
     * @param  list<string>  $createdRoles  Role keys of templates created by this run
     * @param  array<string, list<string>>  $grants  Default grants made by this run, keyed by role key
     * @param  list<string>  $orphans  Stored permission names no module declares any more; kept, never deleted
     */
    public function __construct(
        public array $createdPermissions = [],
        public array $createdRoles = [],
        public array $grants = [],
        public array $orphans = [],
    ) {}

    /**
     * Whether the run created or granted anything.
     */
    public function changedAnything(): bool
    {
        return $this->createdPermissions !== [] || $this->createdRoles !== [] || $this->grants !== [];
    }
}
