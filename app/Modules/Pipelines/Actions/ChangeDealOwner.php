<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Events\DealOwnerChanged;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives a deal to another owner, or to the unassigned queue of a team
 * (DES-0007 "Deal lifecycle"). The owner must be active; the team defaults
 * to the new owner's primary team. `RecordsAudit` records the change and
 * `DealOwnerChanged` is dispatched after commit; nothing happens when owner
 * and team stay the same. The caller authorises `pipelines.deal.assign` on
 * the deal.
 */
class ChangeDealOwner
{
    public function __construct(
        private readonly DealRules $rules,
        private readonly DealTimeline $timeline,
    ) {}

    /**
     * @throws ValidationException keyed `owner_id` or `team_id`
     */
    public function handle(?User $actor, Deal $deal, ?User $owner, ?Team $team = null): Deal
    {
        $ownership = $this->rules->ownership($owner, $team);

        return DB::transaction(function () use ($actor, $deal, $ownership): Deal {
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->id);
            $from = $deal->owner_id;
            $deal->fill($ownership);

            if ($deal->isDirty()) {
                $deal->save();

                if ($deal->owner_id !== $from) {
                    $this->timeline->ownerChanged(
                        $deal,
                        $from === null ? null : User::query()->find($from),
                        $deal->owner_id === null ? null : User::query()->find($deal->owner_id),
                        $actor,
                    );
                }

                DB::afterCommit(fn () => DealOwnerChanged::dispatch($deal->id, $from, $deal->owner_id, $actor?->id));
            }

            return $deal;
        });
    }
}
