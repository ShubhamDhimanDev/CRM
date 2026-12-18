<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\TeamValidationRules;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\TeamData;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\Policies\AccessRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Renames a team or changes its type label (DES-0003 "Teams and users");
 * the parent is changed with `MoveTeam`. Audited as `platform.team.updated`
 * with the changed fields only; a save that changes nothing records nothing.
 *
 * An access Action (DES-0003 amendment 2026-12-14): the actor needs
 * `platform.team.update`, read fresh inside the authorization lock, and an
 * active account (D1, D8). Archived teams are not changed. Names are unique
 * among active siblings.
 */
class UpdateTeam
{
    use TeamValidationRules;

    public function __construct(
        private RecordAudit $recordAudit,
        private RefreshAuthorization $refreshAuthorization,
        private AccessRules $accessRules,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work such as a pack relabelling teams
     *
     * @throws AuthorizationException when the actor is deactivated or lacks `platform.team.update`
     * @throws ValidationException when the team is archived, a field is invalid, or the name is taken
     */
    public function handle(?User $actor, Team $team, TeamData $data): Team
    {
        return DB::transaction(function () use ($actor, $team, $data): Team {
            $this->accessRules->lock();
            $this->accessRules->actor($actor, 'platform.team.update', self::class);
            $team->refresh();

            if ($team->isArchived()) {
                throw ValidationException::withMessages([
                    'team' => __('Archived teams cannot be changed.'),
                ]);
            }

            Validator::make($data->toArray(), $this->teamRules($team->parent_id, $team->id))->validate();

            $team->fill($data->toArray());
            $changed = array_keys($team->getDirty());

            if ($changed === []) {
                return $team;
            }

            $before = array_intersect_key($team->getOriginal(), array_flip($changed));
            $team->save();

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.team.updated',
                subject: $team,
                subjectLabel: $team->name,
                before: $before,
                after: array_intersect_key($data->toArray(), array_flip($changed)),
                actorId: $actor?->id,
            ));

            $this->refreshAuthorization->handle();

            return $team;
        });
    }
}
