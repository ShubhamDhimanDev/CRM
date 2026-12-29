<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Models\EmailSequence;
use Illuminate\Support\Facades\DB;

/**
 * Switches an email sequence on or off (DES-0025). On, it counts for deals
 * that enter the stage from then on; off cancels the emails that wait. The
 * caller authorises `leads.email_sequence.update`.
 */
class SetEmailSequenceActive
{
    public function __construct(private readonly PlanEmailSequence $planEmailSequence) {}

    public function handle(User $actor, EmailSequence $sequence, bool $isActive): EmailSequence
    {
        return DB::transaction(function () use ($actor, $sequence, $isActive): EmailSequence {
            $sequence = EmailSequence::query()->whereNull('archived_at')->lockForUpdate()->findOrFail($sequence->id);
            $sequence->update(['is_active' => $isActive]);
            $this->planEmailSequence->handle($actor, $sequence);

            return $sequence;
        });
    }
}
