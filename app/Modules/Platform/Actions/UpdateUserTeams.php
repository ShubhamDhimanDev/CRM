<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\UserTeamsData;
use App\Modules\Platform\Events\TeamMembershipChanged;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\Policies\AccessRules;
use App\Modules\Platform\Queries\TeamTree;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sets the teams a user belongs to, the teams they manage and their primary
 * team (ADR-0009 section 3, DES-0003 "Teams and users", A5). Audited as
 * `platform.user.teams_changed` with the changed keys before and after; a
 * save that changes nothing records nothing.
 *
 * Memberships decide which teams' records a user sees, so this is an access
 * Action (DES-0003 amendments 2026-12-14 and 2026-12-17). It is the one path
 * that changes a user's teams; `platform.team.update` covers only the team
 * tree. Rules enforced here, so they bind every caller: the actor needs
 * `platform.user.update`, read fresh, and an
 * active account (D1, D8); a non-Owner does not change their own teams or
 * primary team (D4; the Owner is exempt, they already see every record),
 * the teams of a user holding a privileged role (D2), or of a user whose
 * roles are beyond their own grants (D3); a non-Owner adds people only to
 * their own teams and the sub-teams of those, but may take them out of any
 * team (D9). A user with teams has exactly one
 * primary team, one of their teams; new memberships and a new primary team
 * must be active teams. After commit the user's member version is replaced,
 * so their cached visible team ids are never read again, the authorization version is bumped (A10) and
 * `TeamMembershipChanged` is dispatched.
 */
class UpdateUserTeams
{
    public function __construct(
        private RecordAudit $recordAudit,
        private RefreshAuthorization $refreshAuthorization,
        private AccessRules $accessRules,
        private TeamTree $teamTree,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work such as `crm:install` or an accepted invitation
     *
     * @throws AuthorizationException when the delegation limits refuse the change
     * @throws ValidationException when a team does not exist, is archived or is not the actor's to add to, or the primary or managed teams are not among the user's teams
     */
    public function handle(?User $actor, User $user, UserTeamsData $data): void
    {
        DB::transaction(function () use ($actor, $user, $data): void {
            $this->accessRules->lock();
            $held = $this->accessRules->actor($actor, 'platform.user.update', self::class);
            $user->refresh();

            if ($held !== null && ! ($held->isOwner && $held->actorId === $user->id)) {
                $this->accessRules->ensureCanManageUser($held, $user, 'You cannot change your own teams.');
            }

            $teamIds = $this->sortedIds($data->teamIds);
            $managedIds = $this->sortedIds($data->managedTeamIds);
            $current = $this->membershipsOf($user);

            $before = [
                'teams' => array_keys($current),
                'managed_teams' => array_keys(array_filter($current)),
                'primary_team_id' => $user->primary_team_id,
            ];
            $after = [
                'teams' => $teamIds,
                'managed_teams' => $managedIds,
                'primary_team_id' => $data->primaryTeamId,
            ];

            $changed = array_keys(array_filter(
                $after,
                fn (array|int|null $value, string $key): bool => $value !== $before[$key],
                ARRAY_FILTER_USE_BOTH,
            ));

            if ($changed === []) {
                return;
            }

            $this->validate($user, $data, $teamIds, $managedIds, array_keys($current));

            if ($held !== null) {
                $this->accessRules->ensureCanAddToTeams($held, array_values(array_diff($teamIds, array_keys($current))));
            }

            $this->write($user, $current, $teamIds, $managedIds, $data->primaryTeamId);

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.user.teams_changed',
                subject: $user,
                subjectLabel: "{$user->name} <{$user->email}>",
                before: array_intersect_key($before, array_flip($changed)),
                after: array_intersect_key($after, array_flip($changed)),
                actorId: $actor?->id,
            ));

            $this->teamTree->membershipsChanged($user->id);
            $this->refreshAuthorization->handle();

            DB::afterCommit(fn () => TeamMembershipChanged::dispatch($user->id, $actor?->id));
        });
    }

    /**
     * @param  list<int>  $teamIds
     * @param  list<int>  $managedIds
     * @param  list<int>  $currentIds
     *
     * @throws ValidationException
     */
    private function validate(User $user, UserTeamsData $data, array $teamIds, array $managedIds, array $currentIds): void
    {
        $teams = Team::query()->whereKey($teamIds)->get(['id', 'name', 'archived_at'])->keyBy('id');
        $unknown = array_values(array_diff($teamIds, $teams->keys()->all()));

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'teams' => __('These teams do not exist: :teams.', ['teams' => implode(', ', $unknown)]),
            ]);
        }

        $archived = $teams->only(array_diff($teamIds, $currentIds))->filter(fn (Team $team): bool => $team->isArchived());

        if ($archived->isNotEmpty()) {
            throw ValidationException::withMessages([
                'teams' => __('Users cannot join an archived team: :teams.', ['teams' => $archived->pluck('name')->implode(', ')]),
            ]);
        }

        if (array_diff($managedIds, $teamIds) !== []) {
            throw ValidationException::withMessages([
                'managed_teams' => __('A user can only manage teams they belong to.'),
            ]);
        }

        if ($teamIds === [] && $data->primaryTeamId !== null) {
            throw ValidationException::withMessages([
                'primary_team_id' => __('A user without teams has no primary team.'),
            ]);
        }

        if ($teamIds !== [] && ! in_array($data->primaryTeamId, $teamIds, true)) {
            throw ValidationException::withMessages([
                'primary_team_id' => __('The primary team must be one of the user\'s teams.'),
            ]);
        }

        $primary = $data->primaryTeamId === null ? null : $teams->get($data->primaryTeamId);

        if ($primary !== null && $primary->isArchived() && $data->primaryTeamId !== $user->primary_team_id) {
            throw ValidationException::withMessages([
                'primary_team_id' => __('An archived team cannot become a primary team.'),
            ]);
        }
    }

    /**
     * @param  array<int, bool>  $current  Whether the user manages each current team, keyed by team id
     * @param  list<int>  $teamIds
     * @param  list<int>  $managedIds
     */
    private function write(User $user, array $current, array $teamIds, array $managedIds, ?int $primaryTeamId): void
    {
        if ($user->primary_team_id !== $primaryTeamId) {
            $user->primary_team_id = $primaryTeamId;
            $user->save();
        }

        DB::table('team_user')
            ->where('user_id', $user->id)
            ->whereNotIn('team_id', $teamIds)
            ->delete();

        $now = now();

        foreach ($teamIds as $teamId) {
            $isManager = in_array($teamId, $managedIds, true);

            if (! array_key_exists($teamId, $current)) {
                DB::table('team_user')->insert([
                    'team_id' => $teamId,
                    'user_id' => $user->id,
                    'is_manager' => $isManager,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } elseif ($current[$teamId] !== $isManager) {
                DB::table('team_user')
                    ->where('user_id', $user->id)
                    ->where('team_id', $teamId)
                    ->update(['is_manager' => $isManager, 'updated_at' => $now]);
            }
        }
    }

    /**
     * The user's current memberships, read fresh: whether they manage each
     * team, keyed by team id in ascending order.
     *
     * @return array<int, bool>
     */
    private function membershipsOf(User $user): array
    {
        $memberships = [];

        foreach (DB::table('team_user')->where('user_id', $user->id)->orderBy('team_id')->get(['team_id', 'is_manager']) as $row) {
            $memberships[(int) $row->team_id] = (bool) $row->is_manager;
        }

        return $memberships;
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function sortedIds(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }
}
