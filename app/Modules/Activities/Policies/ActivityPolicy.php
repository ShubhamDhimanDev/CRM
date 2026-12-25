<?php

namespace App\Modules\Activities\Policies;

use App\Models\User;
use App\Modules\Activities\Actions\ManualEntryRules;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Models\Activity;
use Illuminate\Support\Facades\Gate;

/**
 * Who may change a timeline entry (DES-0007 K17): the author edits their
 * own notes and deletes their own notes and call logs, and
 * `activities.note.manage` allows both on any entry. Either way the user
 * must still see the record whose timeline holds it. System entries cannot
 * be changed.
 */
class ActivityPolicy
{
    public const string MANAGE_PERMISSION = 'activities.note.manage';

    public function __construct(private readonly TimelineTargetRegistry $targets) {}

    public function update(User $user, Activity $activity): bool
    {
        return $activity->type === ManualEntryRules::NOTE
            && $this->mayChange($user, $activity)
            && $this->canViewTimelineOf($user, $activity);
    }

    public function delete(User $user, Activity $activity): bool
    {
        return in_array($activity->type, [ManualEntryRules::NOTE, ManualEntryRules::CALL], true)
            && $this->mayChange($user, $activity)
            && $this->canViewTimelineOf($user, $activity);
    }

    /**
     * The author check alone, for a timeline the user already sees.
     */
    public function mayChange(User $user, Activity $activity): bool
    {
        return ($activity->actor_id !== null && $activity->actor_id === $user->id)
            || $user->can(self::MANAGE_PERMISSION);
    }

    private function canViewTimelineOf(User $user, Activity $activity): bool
    {
        $record = $activity->context;

        return $record !== null
            && $this->targets->forRecord($record) !== null
            && Gate::forUser($user)->allows('view', $record);
    }
}
