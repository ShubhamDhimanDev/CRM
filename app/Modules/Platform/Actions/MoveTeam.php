<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\TeamValidationRules;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\Policies\AccessRules;
use App\Modules\Platform\Queries\TeamTree;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Moves a team, with its sub-teams, under another parent or to the root
 * (DES-0003 "Teams and users"). Audited as `platform.team.moved` with the
 * parent before and after; a move to the current parent records nothing.
 *
 * Moving a team changes the visible teams of everyone above it, so this is
 * an access Action (DES-0003 amendment 2026-12-14): the actor needs
 * `platform.team.update`, read fresh inside the authorization lock, and an
 * active account (D1, D8), and a non-Owner moves only their own teams and
 * the sub-teams of those, so they cannot widen their own `team` scope this
 * way (D9). Refused: moving an archived team, moving
 * under an archived team, under the team itself or one of its descendants
 * (a cycle), deeper than `Team::MAX_DEPTH` levels for any sub-team, or next
 * to an active sibling with the same name. After commit the tree version
 * changes and the authorization version is bumped (A10).
 */
class MoveTeam
{
    use TeamValidationRules;

    public function __construct(
        private RecordAudit $recordAudit,
        private RefreshAuthorization $refreshAuthorization,
        private AccessRules $accessRules,
        private TeamTree $teamTree,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work
     * @param  Team|null  $parent  The new parent; null to make the team a root team
     *
     * @throws AuthorizationException when the actor is deactivated or lacks `platform.team.update`
     * @throws ValidationException when the team is not the actor's to move, the move breaks a tree rule or the name is taken under the new parent
     */
    public function handle(?User $actor, Team $team, ?Team $parent): Team
    {
        return DB::transaction(function () use ($actor, $team, $parent): Team {
            $this->accessRules->lock();
            $held = $this->accessRules->actor($actor, 'platform.team.update', self::class);
            $team->refresh();
            $parent?->refresh();

            $beforeParentId = $team->parent_id;

            if ($beforeParentId === $parent?->id) {
                return $team;
            }

            if ($held !== null) {
                $this->accessRules->ensureCanMoveTeam($held, $team);
            }

            $this->ensureCanMove($team, $parent);

            Validator::make(['name' => $team->name], [
                'name' => $this->teamRules($parent?->id, $team->id)['name'],
            ])->validate();

            $team->parent_id = $parent?->id;
            $team->save();

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.team.moved',
                subject: $team,
                subjectLabel: $team->name,
                before: ['parent_id' => $beforeParentId],
                after: ['parent_id' => $parent?->id],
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
    private function ensureCanMove(Team $team, ?Team $parent): void
    {
        if ($team->isArchived()) {
            throw ValidationException::withMessages([
                'team' => __('Archived teams cannot be changed.'),
            ]);
        }

        if ($parent === null) {
            return;
        }

        if ($parent->isArchived()) {
            throw ValidationException::withMessages([
                'parent_id' => __('Teams cannot be added under an archived team.'),
            ]);
        }

        $parents = TeamTree::freshParents();

        if (in_array($parent->id, TeamTree::withDescendants($parents, [$team->id]), true)) {
            throw ValidationException::withMessages([
                'parent_id' => __('A team cannot be moved under itself or one of its sub-teams.'),
            ]);
        }

        if (TeamTree::depthOf($parents, $parent->id) + TeamTree::heightOf($parents, $team->id) > Team::MAX_DEPTH) {
            throw ValidationException::withMessages([
                'parent_id' => __('Teams can be nested at most :depth levels deep.', ['depth' => Team::MAX_DEPTH]),
            ]);
        }
    }
}
