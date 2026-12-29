<?php

namespace App\Modules\Scheduling\Actions;

use App\Models\User;
use App\Modules\Scheduling\Enums\ServiceReminderStatus;
use App\Modules\Scheduling\Models\ServiceReminder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes a service reminder that is no longer needed, for example because the
 * customer sold the vehicle (DES-0028). The caller authorises `update`.
 */
class DismissServiceReminder
{
    /**
     * @throws ValidationException keyed `reminder`
     */
    public function handle(User $actor, ServiceReminder $reminder): ServiceReminder
    {
        return DB::transaction(function () use ($actor, $reminder): ServiceReminder {
            $reminder = SaveServiceReminder::lockOpen($reminder);
            $reminder->fill(['status' => ServiceReminderStatus::Dismissed, 'closed_at' => now(), 'closed_by' => $actor->id])->save();

            return $reminder;
        });
    }
}
