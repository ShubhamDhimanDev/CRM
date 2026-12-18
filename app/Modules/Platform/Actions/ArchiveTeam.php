<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\Policies\AccessRules;
use App\Modules\Platform\Queries\TeamTree;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Removes a team from use by archiving it (DES-0003 A6): teams are never
 * deleted, so records and audit rows in other modules keep valid
 * references. An archived team keeps its members and the visibility of its
 * old records, takes no new members or sub-teams, and its name is free for
 * a new sibling. Audited as `platform.team.archived`; archiving an archived
 * team records nothing.
 *
 * An access Action (DES-0003 amendment 2026-12-14): the actor needs
 * `platform.team.update`, read fresh inside the authorization lock, and an
 * active account (D1, D8). A team with active sub-teams is refused: archive
 * or move them first. After commit the tree version changes and the
 * authorization version is bumped (A10).
 */
class ArchiveTeam
{
    public function __construct(
        private RecordAudit $recordAudit,
        private RefreshAuthorization $refreshAuthorization,
        private AccessRules $accessRules,
        private TeamTree $teamTree,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work
     *
     * @throws AuthorizationException when the actor is deactivated or lacks `platform.team.update`
     * @throws ValidationException when the team has active sub-teams
     */
    public function handle(?User $actor, Team $team): Team
    {
        return DB::transaction(function () use ($actor, $team): Team {
            $this->accessRules->lock();
            $this->accessRules->actor($actor, 'platform.team.update', self::class);
            $team->refresh();

            if ($team->isArchived()) {
                return $team;
            }

            if ($team->children()->whereNull('archived_at')->exists()) {
                throw ValidationException::withMessages([
                    'team' => __('Archive or move the sub-teams of :team first.', ['team' => $team->name]),
                ]);
            }

            $team->archived_at = now();
            $team->save();

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.team.archived',
                subject: $team,
                subjectLabel: $team->name,
                before: ['archived_at' => null],
                after: ['archived_at' => $team->archived_at],
                actorId: $actor?->id,
            ));

            $this->teamTree->treeChanged();
            $this->refreshAuthorization->handle();

            return $team;
        });
    }
}
