<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\TeamValidationRules;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\TeamData;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\Policies\AccessRules;
use App\Modules\Platform\Queries\TeamTree;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Creates a team, at the root or under a parent (ADR-0009 section 3,
 * DES-0003 "Teams and users"). Audited as `platform.team.created`.
 *
 * The team tree decides who sees which records, so this is an access Action
 * (DES-0003 amendment 2026-12-14): the actor needs `platform.team.update`,
 * read fresh inside the authorization lock, and an active account (D1, D8).
 * The parent must be an active team and the new team may sit at most
 * `Team::MAX_DEPTH` levels deep; names are unique among active siblings.
 * After commit the tree version changes and the authorization version is
 * bumped (A10).
 */
class CreateTeam
{
    use TeamValidationRules;

    public function __construct(
        private RecordAudit $recordAudit,
        private RefreshAuthorization $refreshAuthorization,
        private AccessRules $accessRules,
        private TeamTree $teamTree,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work such as a pack seeding teams
     * @param  Team|null  $parent  The parent team; null for a root team
     *
     * @throws AuthorizationException when the actor is deactivated or lacks `platform.team.update`
     * @throws ValidationException when a field is invalid, the name is taken, or the parent is archived or too deep
     */
    public function handle(?User $actor, TeamData $data, ?Team $parent = null): Team
    {
        return DB::transaction(function () use ($actor, $data, $parent): Team {
            $this->accessRules->lock();
            $this->accessRules->actor($actor, 'platform.team.update', self::class);

            $parent?->refresh();

            Validator::make($data->toArray(), $this->teamRules($parent?->id))->validate();

            if ($parent !== null) {
                $this->ensureCanHoldChild($parent);
            }

            $team = Team::query()->create([
                ...$data->toArray(),
                'parent_id' => $parent?->id,
            ]);

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.team.created',
                subject: $team,
                subjectLabel: $team->name,
                after: [...$data->toArray(), 'parent_id' => $parent?->id],
                actorId: $actor?->id,
            ));

            $this->teamTree->treeChanged();
            $this->refreshAuthorization->handle();

            return $team;
        });
    }

    /**
     * @throws ValidationException
     */
    private function ensureCanHoldChild(Team $parent): void
    {
        if ($parent->isArchived()) {
            throw ValidationException::withMessages([
                'parent_id' => __('Teams cannot be added under an archived team.'),
            ]);
        }

        if (TeamTree::depthOf(TeamTree::freshParents(), $parent->id) + 1 > Team::MAX_DEPTH) {
            throw ValidationException::withMessages([
                'parent_id' => __('Teams can be nested at most :depth levels deep.', ['depth' => Team::MAX_DEPTH]),
            ]);
        }
    }
}
