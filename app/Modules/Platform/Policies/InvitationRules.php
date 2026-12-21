<?php

namespace App\Modules\Platform\Policies;

use App\Models\User;
use App\Modules\Platform\Models\Invitation;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Models\Team;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The checks the invitation Actions share (DES-0003 "Users and
 * invitations"): the invited roles and teams exist and can be given, and the
 * email belongs to nobody yet. The delegation limits on the roles (D2, D3,
 * D6) are `AccessRules`'; these are the data checks around them. Call them
 * inside the access Action's transaction, after the authorization lock, so
 * they read current data.
 */
final class InvitationRules
{
    /**
     * The roles with the given keys on the default guard.
     *
     * @param  list<string>  $roleNames
     * @return Collection<int, Role>
     *
     * @throws ValidationException when a role does not exist
     */
    public function roles(array $roleNames): Collection
    {
        $roleNames = array_values(array_unique($roleNames));

        $roles = Role::query()
            ->where('guard_name', config('auth.defaults.guard'))
            ->whereIn('name', $roleNames)
            ->orderBy('name')
            ->get();

        $unknown = array_values(array_diff($roleNames, $roles->pluck('name')->all()));

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'roles' => __('These roles do not exist: :roles.', ['roles' => implode(', ', $unknown)]),
            ]);
        }

        return $roles;
    }

    /**
     * The teams exist and are active, and the primary team is one of them
     * (A5): a person with teams has exactly one primary team.
     *
     * @param  list<int>  $teamIds
     *
     * @throws ValidationException
     */
    public function ensureTeamsJoinable(array $teamIds, ?int $primaryTeamId): void
    {
        $teams = Team::query()->whereKey($teamIds)->get(['id', 'name', 'archived_at'])->keyBy('id');
        $unknown = array_values(array_diff($teamIds, $teams->keys()->all()));

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'teams' => __('These teams do not exist: :teams.', ['teams' => implode(', ', $unknown)]),
            ]);
        }

        $archived = $teams->filter(fn (Team $team): bool => $team->isArchived());

        if ($archived->isNotEmpty()) {
            throw ValidationException::withMessages([
                'teams' => __('Users cannot join an archived team: :teams.', ['teams' => $archived->pluck('name')->implode(', ')]),
            ]);
        }

        if ($teamIds === [] && $primaryTeamId !== null) {
            throw ValidationException::withMessages([
                'primary_team_id' => __('A user without teams has no primary team.'),
            ]);
        }

        if ($teamIds !== [] && ! in_array($primaryTeamId, $teamIds, true)) {
            throw ValidationException::withMessages([
                'primary_team_id' => __('The primary team must be one of the user\'s teams.'),
            ]);
        }
    }

    /**
     * Nobody uses the email yet: no user (compared case-insensitively, like
     * sign-in) and no other open invitation (resend that one instead).
     *
     * @param  int|null  $exceptInvitationId  The invitation being resent
     *
     * @throws ValidationException
     */
    public function ensureEmailAvailable(string $email, ?int $exceptInvitationId = null): void
    {
        if (User::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->exists()) {
            throw ValidationException::withMessages([
                'email' => __('A user with this email already exists.'),
            ]);
        }

        $openInvitation = Invitation::query()
            ->where('email', mb_strtolower($email))
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->when($exceptInvitationId !== null, fn ($invitations) => $invitations->whereKeyNot($exceptInvitationId))
            ->exists();

        if ($openInvitation) {
            throw ValidationException::withMessages([
                'email' => __('This email already has an open invitation. Resend or revoke it instead.'),
            ]);
        }
    }
}
