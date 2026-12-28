<?php

namespace App\Modules\Assistant\Listeners;

use App\Models\User;
use App\Modules\Assistant\Actions\DisconnectAssistant;
use App\Modules\Platform\Events\UserDeactivated;

/**
 * A deactivated user's Claude does not get back in after a reactivation.
 */
class DisconnectDeactivatedUser
{
    public function __construct(private readonly DisconnectAssistant $disconnectAssistant) {}

    public function handle(UserDeactivated $event): void
    {
        $user = User::query()->find($event->userId);

        if ($user !== null) {
            $this->disconnectAssistant->handle(User::query()->find($event->actorId), $user);
        }
    }
}
