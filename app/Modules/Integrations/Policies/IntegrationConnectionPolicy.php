<?php

namespace App\Modules\Integrations\Policies;

use App\Models\User;
use App\Modules\Integrations\Models\IntegrationConnection;

/**
 * Who may see and manage integration connections (DES-0004
 * "Authorization & tenancy"). Platform's `Gate::before` denies every
 * ability while Integrations is switched off and allows the active Owner
 * everything else.
 */
class IntegrationConnectionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('integrations.connection.view');
    }

    public function create(User $user): bool
    {
        return $user->can('integrations.connection.manage');
    }

    public function update(User $user, IntegrationConnection $connection): bool
    {
        return $user->can('integrations.connection.manage');
    }

    /**
     * Queue a health check now.
     */
    public function check(User $user, IntegrationConnection $connection): bool
    {
        return $user->can('integrations.connection.manage');
    }

    /**
     * Disconnect.
     */
    public function delete(User $user, IntegrationConnection $connection): bool
    {
        return $user->can('integrations.connection.manage');
    }
}
