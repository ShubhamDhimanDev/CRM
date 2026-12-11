<?php

namespace App\Modules\Platform\Listeners;

use App\Modules\Platform\Enums\ContextKey;
use Illuminate\Log\Context\Events\ContextDehydrating;
use Illuminate\Support\Facades\Auth;

/**
 * Puts the signed-in user's id into the Context a queued job carries
 * (DES-0003 "Request metadata"), so the job's audit entries name that user.
 *
 * Runs when the Context is dehydrated into a job payload, that is at
 * dispatch time, and changes only the payload's copy. A user who signs in
 * during the request is captured; after a sign-out nobody is. A job
 * dispatched by another job keeps the actor it inherited.
 */
class CaptureActorForQueuedWork
{
    public function handle(ContextDehydrating $event): void
    {
        $user = Auth::user();

        if ($user !== null) {
            $event->context->addHidden(ContextKey::ActorId->value, $user->getAuthIdentifier());
        }
    }
}
