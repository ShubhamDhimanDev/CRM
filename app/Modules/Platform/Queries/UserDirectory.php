<?php

namespace App\Modules\Platform\Queries;

use App\Models\User;
use App\Modules\Platform\Data\HeldGrants;
use App\Modules\Platform\Models\Invitation;
use App\Modules\Platform\Policies\AccessRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The users and open invitations of the users admin page (TASK-0024), one
 * page at a time, with what the signed-in user may do to each (DES-0003
 * "Errors the user sees": offer only what the server allows). Those flags
 * are advisory; the access Actions decide on fresh data.
 */
class UserDirectory
{
    public const int PER_PAGE = 25;

    public function __construct(private readonly AccessRules $accessRules) {}

    /**
     * Users by name, deactivated users last.
     *
     * @param  HeldGrants|null  $manager  The actor's grants when they may update users; null for a read-only list
     * @param  string  $search  Part of a name or email
     * @param  bool|null  $active  Only active or only deactivated users; null for both
     * @param  int|null  $teamId  Only direct members of the team
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function users(User $actor, ?HeldGrants $manager, string $search = '', ?bool $active = null, ?int $teamId = null): LengthAwarePaginator
    {
        $page = $this->page(User::query()
            ->select(['id', 'name', 'email', 'primary_team_id', 'deactivated_at'])
            ->with('roles:id,name,label')
            ->when($search !== '', function (Builder $users) use ($search): void {
                $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';

                $users->where(fn (Builder $match) => $match
                    ->whereRaw("lower(name) like ? escape '!'", [$pattern])
                    ->orWhereRaw("lower(email) like ? escape '!'", [$pattern]));
            })
            ->when($active === true, fn (Builder $users) => $users->whereNull('deactivated_at'))
            ->when($active === false, fn (Builder $users) => $users->whereNotNull('deactivated_at'))
            ->when($teamId !== null, fn (Builder $users) => $users->whereIn('id', DB::table('team_user')->where('team_id', $teamId)->select('user_id')))
            ->orderByRaw('case when deactivated_at is null then 0 else 1 end')
            ->orderBy('name')
            ->orderBy('id'), 'page');

        $memberships = DB::table('team_user')
            ->whereIn('user_id', $page->getCollection()->modelKeys())
            ->orderBy('team_id')
            ->get(['user_id', 'team_id', 'is_manager'])
            ->groupBy('user_id');

        $refusals = $manager === null ? [] : $this->accessRules->refusalsToManageFor($manager, $page->getCollection());

        return $page->through(fn (User $user): array => $this->userProps(
            $user,
            $actor,
            $manager,
            $refusals[$user->id] ?? null,
            $memberships->get($user->id) ?? new Collection,
        ));
    }

    /**
     * Invitations that are neither accepted nor revoked, newest first,
     * expired ones included: they can be resent.
     *
     * @param  HeldGrants  $inviter  The actor's grants
     * @param  list<array{name: string, label: string, privileged: bool, assignable: bool}>  $roles  As `AccessRules::rolesFor()` returns them
     * @param  list<int>  $joinableTeamIds  Active teams the actor may invite into
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function openInvitations(HeldGrants $inviter, array $roles, array $joinableTeamIds): LengthAwarePaginator
    {
        $rolesByName = array_column($roles, null, 'name');

        return $this->page(Invitation::query()
            ->select(['id', 'email', 'name', 'role_names', 'team_ids', 'primary_team_id', 'invited_by', 'expires_at'])
            ->with('inviter:id,name')
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->orderByDesc('id'), 'invitations')
            ->through(fn (Invitation $invitation): array => $this->invitationProps($invitation, $inviter, $rolesByName, $joinableTeamIds));
    }

    /**
     * The requested page, or the last one when the list has become shorter:
     * after a change to the only row of the last page there would otherwise
     * be nothing to see and no way back.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return LengthAwarePaginator<int, TModel>
     */
    private function page(Builder $query, string $pageName): LengthAwarePaginator
    {
        $page = $query->paginate(self::PER_PAGE, pageName: $pageName);

        if ($page->currentPage() > $page->lastPage()) {
            $page = $query->paginate(self::PER_PAGE, pageName: $pageName, page: $page->lastPage());
        }

        return $page->withQueryString();
    }

    /**
     * @param  Collection<int, stdClass>  $memberships  The user's rows of `team_user`
     * @return array<string, mixed>
     */
    private function userProps(User $user, User $actor, ?HeldGrants $manager, ?string $refusal, Collection $memberships): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->roles
                ->map(fn (mixed $role): array => ['name' => (string) $role->getAttribute('name'), 'label' => (string) $role->getAttribute('label')])
                ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all(),
            'teams' => $memberships
                ->map(fn (object $row): array => ['id' => (int) $row->team_id, 'isManager' => (bool) $row->is_manager])
                ->values()
                ->all(),
            'primaryTeamId' => $user->primary_team_id,
            'isActive' => $user->deactivated_at === null,
            'isSelf' => $user->is($actor),
            ...$this->permitted($user, $actor, $manager, $refusal),
        ];
    }

    /**
     * @param  array<string, array{name: string, label: string, privileged: bool, assignable: bool}>  $rolesByName
     * @param  list<int>  $joinableTeamIds
     * @return array<string, mixed>
     */
    private function invitationProps(Invitation $invitation, HeldGrants $inviter, array $rolesByName, array $joinableTeamIds): array
    {
        $rolesExist = $invitation->role_names !== []
            && array_diff($invitation->role_names, array_keys($rolesByName)) === [];
        $canAssign = $inviter->isOwner || array_all(
            $invitation->role_names,
            fn (string $name): bool => $rolesByName[$name]['assignable'] ?? true,
        );
        $canJoin = array_diff($invitation->team_ids, $joinableTeamIds) === [];

        return [
            'id' => $invitation->id,
            'email' => $invitation->email,
            'name' => $invitation->name,
            'roles' => array_map(fn (string $name): array => ['name' => $name, 'label' => $rolesByName[$name]['label'] ?? $name], $invitation->role_names),
            'teamIds' => $invitation->team_ids,
            'inviterName' => $invitation->inviter->name,
            'expiresAt' => $invitation->expires_at->toIso8601String(),
            'isExpired' => $invitation->isExpired(),
            'canResend' => $rolesExist && $canAssign && $canJoin,
            'canRevoke' => $canAssign,
        ];
    }

    /**
     * What the actor may change on the user, and the reason when it is not
     * everything (D2-D4). An Owner may change their own teams, nothing else
     * of their own access.
     *
     * @return array{can: array{updateRoles: bool, updateTeams: bool, updateStatus: bool}, blockedReason: string|null}
     */
    private function permitted(User $user, User $actor, ?HeldGrants $manager, ?string $refusal): array
    {
        $isSelf = $user->is($actor);
        $mayManage = $manager !== null && ! $isSelf && $refusal === null;

        return [
            'can' => [
                'updateRoles' => $mayManage,
                'updateTeams' => $mayManage || ($manager !== null && $isSelf && $manager->isOwner),
                'updateStatus' => $mayManage,
            ],
            'blockedReason' => match (true) {
                $manager === null => null,
                ! $isSelf => $refusal,
                $manager->isOwner => (string) __('You cannot change your own roles or deactivate your own account.'),
                default => (string) __('You cannot change your own access.'),
            },
        ];
    }
}
