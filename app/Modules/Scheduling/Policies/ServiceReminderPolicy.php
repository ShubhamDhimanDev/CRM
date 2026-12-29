<?php

namespace App\Modules\Scheduling\Policies;

use App\Models\User;
use App\Modules\Scheduling\Models\ServiceReminder;

/**
 * A service reminder belongs to its contact (DES-0028).
 */
class ServiceReminderPolicy
{
    public function view(User $user, ServiceReminder $reminder): bool
    {
        return $user->can('view', $reminder->contact);
    }

    public function update(User $user, ServiceReminder $reminder): bool
    {
        return ! $reminder->contact->trashed() && $user->can('update', $reminder->contact);
    }
}
