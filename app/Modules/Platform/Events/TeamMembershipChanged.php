<?php

namespace App\Modules\Platform\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A user's teams, managed teams or primary team changed; dispatched after
 * commit by `Actions\UpdateUserTeams` (DES-0001 "Events"). Carries ids only.
 */
final readonly class TeamMembershipChanged
{
    use Dispatchable;

    /**
     * @param  int  $userId  The user whose memberships changed
     * @param  int|null  $actorId  The user who made the change; null for the system (`crm:install`, an accepted invitation, packs)
     */
    public function __construct(
        public int $userId,
        public ?int $actorId = null,
    ) {}
}
