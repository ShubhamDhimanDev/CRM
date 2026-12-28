<?php

namespace App\Modules\Leads\Queries;

use App\Models\User;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Queries\RoleHolders;
use App\Modules\Platform\Queries\TeamManagers;

/**
 * Who is told when a lead needs a manager (DES-0007 "First response",
 * DES-0021 "Alert"): the managers of its team who may see it, else the Owners.
 */
class LeadManagers
{
    public function __construct(
        private readonly TeamManagers $teamManagers,
        private readonly RoleHolders $roleHolders,
    ) {}

    /**
     * @param  int|null  $exceptId  A user who knows already, also when they manage the team themself
     * @return list<User>
     */
    public function of(Deal $deal, ?int $exceptId = null): array
    {
        $managers = array_values(array_filter(
            $this->teamManagers->of($deal->team_id)->all(),
            fn (User $user): bool => $user->id !== $exceptId && $user->can('view', $deal),
        ));

        return $managers === [] ? array_values($this->roleHolders->activeUsersWith(DefaultRole::Owner)->all()) : $managers;
    }
}
