<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Models\EmailSequence;
use Illuminate\Support\Facades\DB;

/**
 * Takes an email sequence away for good (DES-0025) and cancels its emails
 * that wait. The row stays for the automation log. The caller authorises
 * `leads.email_sequence.update`.
 */
class RemoveEmailSequence
{
    public function __construct(private readonly PlanEmailSequence $planEmailSequence) {}

    public function handle(User $actor, EmailSequence $sequence): void
    {
        DB::transaction(function () use ($actor, $sequence): void {
            $sequence = EmailSequence::query()->whereNull('archived_at')->lockForUpdate()->findOrFail($sequence->id);
            $sequence->update(['is_active' => false, 'archived_at' => now()]);
            $this->planEmailSequence->handle($actor, $sequence);
        });
    }
}
