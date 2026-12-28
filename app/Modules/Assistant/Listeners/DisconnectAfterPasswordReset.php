<?php

namespace App\Modules\Assistant\Listeners;

use App\Models\User;
use App\Modules\Assistant\Actions\DisconnectAssistant;
use Illuminate\Auth\Events\PasswordReset;

/**
 * Whoever resets a password may have lost control of the account, so a
 * Claude that somebody connected to it is disconnected.
 */
class DisconnectAfterPasswordReset
{
    public function __construct(private readonly DisconnectAssistant $disconnectAssistant) {}

    public function handle(PasswordReset $event): void
    {
        if ($event->user instanceof User) {
            $this->disconnectAssistant->handle($event->user, $event->user);
        }
    }
}
