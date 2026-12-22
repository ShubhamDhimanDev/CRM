<?php

namespace App\Modules\Pipelines\Policies;

use App\Models\User;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\RecordVisibility;

/**
 * Record checks for deals (ADR-0009, DES-0007 "Authorization & tenancy"):
 * each scoped permission at the user's scope through `RecordVisibility`.
 * An unassigned deal is reached by `.team` users of its team and by `.all`.
 * Platform's gate answers the active Owner first.
 */
class DealPolicy
{
    public function __construct(private readonly RecordVisibility $visibility) {}

    public function view(User $user, Deal $deal): bool
    {
        return $this->visibility->allows($user, 'pipelines.deal.view', $deal);
    }

    public function update(User $user, Deal $deal): bool
    {
        return $this->visibility->allows($user, 'pipelines.deal.update', $deal);
    }

    public function assign(User $user, Deal $deal): bool
    {
        return $this->visibility->allows($user, 'pipelines.deal.assign', $deal);
    }

    public function reopen(User $user, Deal $deal): bool
    {
        return $this->visibility->allows($user, 'pipelines.deal.reopen', $deal);
    }

    public function delete(User $user, Deal $deal): bool
    {
        return $this->visibility->allows($user, 'pipelines.deal.delete', $deal);
    }
}
