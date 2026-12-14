<?php

namespace App\Modules\Platform\Actions;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Makes authorization changes visible on the next request (ADR-0009 section 6,
 * DES-0003 A10): resets spatie's permission cache and bumps the authorization
 * version that keys the `auth.permissions` once prop.
 *
 * Called by every Platform Action that changes roles, grants or role
 * assignments. It runs after the caller's transaction commits, so no other
 * request can rebuild the cache from data that is not committed yet.
 */
class RefreshAuthorization
{
    /**
     * Cache key of the authorization version (DES-0003 "Record visibility" cache table).
     */
    public const string VERSION_KEY = 'platform:authz-version';

    public function __construct(
        private PermissionRegistrar $permissionRegistrar,
        private Cache $cache,
    ) {}

    public function handle(): void
    {
        DB::afterCommit(function (): void {
            $this->permissionRegistrar->forgetCachedPermissions();

            if ($this->cache->increment(self::VERSION_KEY) === false) {
                $this->cache->forever(self::VERSION_KEY, 1);
            }
        });
    }

    /**
     * The current authorization version; 0 until the first change.
     */
    public function version(): int
    {
        $version = $this->cache->get(self::VERSION_KEY, 0);

        return is_numeric($version) ? (int) $version : 0;
    }
}
