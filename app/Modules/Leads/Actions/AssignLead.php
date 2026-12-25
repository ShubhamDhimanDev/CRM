<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Data\AssignmentConditions;
use App\Modules\Leads\Data\Settings\LeadAssignmentSettings;
use App\Modules\Leads\Enums\AssignmentStrategy;
use App\Modules\Leads\Models\AssignmentRule;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Pipelines\Actions\ChangeDealOwner;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Models\Team;
use Illuminate\Support\Facades\DB;

/**
 * Gives a deal the owner and team of the first active assignment rule that
 * matches it (DES-0007 "Assignment", #17), else the defaults of
 * `leads.assignment`. With neither, the deal keeps the owner it has.
 *
 * `round_robin` takes the next active user after the last one, with the rule
 * locked, so two leads at once get different users; `fixed` its one user. A
 * matching rule without an active user is passed over, so that a lead does
 * not wait for somebody who left. An archived team counts as not set.
 */
class AssignLead
{
    public function __construct(
        private readonly ChangeDealOwner $changeDealOwner,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  int|null  $exceptUserId  Somebody who must not get it, such as the owner who did not respond; without anybody else the deal keeps its owner
     */
    public function handle(Deal $deal, ?int $exceptUserId = null): Deal
    {
        return DB::transaction(function () use ($deal, $exceptUserId): Deal {
            [$owner, $team] = $this->byRule($deal, $exceptUserId) ?? $this->byDefault($exceptUserId);

            if ($owner === null && ($team === null || $exceptUserId !== null)) {
                return $deal;
            }

            return $this->changeDealOwner->handle(null, $deal, $owner, $team);
        });
    }

    /**
     * @return array{User, Team|null}|null
     */
    private function byRule(Deal $deal, ?int $exceptUserId): ?array
    {
        $attribution = LeadAttribution::query()->where('deal_id', $deal->id)->first();
        $rules = AssignmentRule::query()
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        foreach ($rules as $rule) {
            if (! AssignmentConditions::fromArray($rule->conditions)->matches($deal, $attribution)) {
                continue;
            }

            $owner = $this->takeUser($rule, $exceptUserId);

            if ($owner !== null) {
                return [$owner, $this->activeTeam($rule->team_id)];
            }
        }

        return null;
    }

    /**
     * The rule's next user, who becomes its last one. The turn is written
     * past the model: it is no change of the rule, so nothing to audit.
     */
    private function takeUser(AssignmentRule $rule, ?int $exceptUserId): ?User
    {
        $rule = AssignmentRule::query()->lockForUpdate()->findOrFail($rule->id);
        $users = $rule->users()->get()->values();
        $lastIndex = $rule->strategy === AssignmentStrategy::Fixed
            ? false
            : $users->search(fn (User $user): bool => $user->id === $rule->last_assigned_user_id);
        $first = $lastIndex === false ? 0 : $lastIndex + 1;

        for ($turn = 0; $turn < $users->count(); $turn++) {
            $user = $users->get(($first + $turn) % $users->count());

            if ($user !== null && $user->deactivated_at === null && $user->id !== $exceptUserId) {
                AssignmentRule::query()->toBase()->where('id', $rule->id)->update(['last_assigned_user_id' => $user->id]);

                return $user;
            }
        }

        return null;
    }

    /**
     * @return array{User|null, Team|null}
     */
    private function byDefault(?int $exceptUserId): array
    {
        $defaults = $this->settings->get(LeadAssignmentSettings::class);
        $owner = $defaults->default_owner_id === null || $defaults->default_owner_id === $exceptUserId
            ? null
            : User::query()->whereNull('deactivated_at')->find($defaults->default_owner_id);

        return [$owner, $this->activeTeam($defaults->default_team_id)];
    }

    private function activeTeam(?int $teamId): ?Team
    {
        return $teamId === null ? null : Team::query()->whereNull('archived_at')->find($teamId);
    }
}
