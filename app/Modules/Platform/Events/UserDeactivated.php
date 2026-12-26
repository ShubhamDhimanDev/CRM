<?php

namespace App\Modules\Platform\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A user can no longer sign in; dispatched after commit by
 * `Actions\DeactivateUser`, so modules can end what works in the user's name
 * (DES-0012 E8). Carries ids only.
 */
final readonly class UserDeactivated
{
    use Dispatchable;

    /**
     * @param  int  $userId  The user who was deactivated
     * @param  int|null  $actorId  The user who made the change; null for the system
     */
    public function __construct(
        public int $userId,
        public ?int $actorId = null,
    ) {}
}
