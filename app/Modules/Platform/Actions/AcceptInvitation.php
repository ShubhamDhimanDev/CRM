<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\UserTeamsData;
use App\Modules\Platform\Models\Invitation;
use App\Modules\Platform\Policies\AccessRules;
use App\Modules\Platform\Policies\InvitationRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Accepts an invitation (DES-0003 "Users and invitations", A7): creates the
 * user with the invitation's email, the chosen name and password, a verified
 * email, and the invited roles, teams and primary team, then marks the
 * invitation accepted. Audited as `platform.invitation.accepted` with the
 * new user as the actor; the role and team changes are audited by
 * `UpdateUserRoles` and `UpdateUserTeams`.
 *
 * Inside the authorization lock the invitation row is locked and must be
 * open and not expired. D6 is re-checked on current data: the inviter is
 * still active, still holds `platform.user.invite` and could still assign
 * every role (D2, D3 with the inviter's grants and the roles' grants as they
 * are now) and is still in the invited teams (D9); the roles and teams must
 * still exist and the teams be active.
 * Any refusal writes nothing and asks for a new invitation. After the check
 * the roles and teams are set as trusted system work (D7, null actor).
 *
 * The caller signs the new user in.
 */
class AcceptInvitation
{
    public function __construct(
        private RecordAudit $recordAudit,
        private AccessRules $accessRules,
        private InvitationRules $invitationRules,
        private UpdateUserRoles $updateUserRoles,
        private UpdateUserTeams $updateUserTeams,
    ) {}

    /**
     * @param  string  $token  The plain token from the emailed link
     * @param  string  $name  The new user's name
     * @param  string  $password  The new user's password, already validated
     *
     * @throws ValidationException under `token` when the link is unknown or can no longer be accepted
     */
    public function handle(string $token, string $name, string $password): User
    {
        return DB::transaction(function () use ($token, $name, $password): User {
            $this->accessRules->lock();

            $invitation = Invitation::query()
                ->where('token_hash', Invitation::hashToken($token))
                ->lockForUpdate()
                ->first();

            if ($invitation === null || ! $invitation->canBeAccepted()) {
                throw $this->cannotBeAccepted();
            }

            $this->recheck($invitation);

            $user = new User([
                'name' => $name,
                'email' => $invitation->email,
                'password' => $password,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $this->updateUserRoles->handle(null, $user, $invitation->role_names);

            if ($invitation->team_ids !== []) {
                $this->updateUserTeams->handle(null, $user, new UserTeamsData($invitation->team_ids, $invitation->primary_team_id));
            }

            $invitation->accepted_at = now()->toImmutable();
            $invitation->accepted_user_id = $user->id;
            $invitation->save();

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.invitation.accepted',
                subject: $invitation,
                subjectLabel: $invitation->email,
                after: ['accepted_user_id' => $user->id],
                context: [
                    'invited_by' => $invitation->invited_by,
                    'roles' => $invitation->role_names,
                    'teams' => $invitation->team_ids,
                    'primary_team_id' => $invitation->primary_team_id,
                ],
                actorId: $user->id,
            ));

            return $user;
        });
    }

    /**
     * D6 at acceptance, on current data: the inviter may still hand out
     * every role, and the roles, teams and email are still usable.
     *
     * @throws ValidationException
     */
    private function recheck(Invitation $invitation): void
    {
        $inviter = User::query()->find($invitation->invited_by);

        if ($inviter === null) {
            throw $this->cannotBeAccepted();
        }

        try {
            $held = $this->accessRules->actor($inviter, 'platform.user.invite', self::class);
            $roles = $this->invitationRules->roles($invitation->role_names);

            if ($held !== null) {
                $this->accessRules->ensureCanAssign($held, $roles);
                $this->accessRules->ensureCanInviteIntoTeams($held, $invitation->team_ids);
            }

            $this->invitationRules->ensureTeamsJoinable($invitation->team_ids, $invitation->primary_team_id);
        } catch (AuthorizationException|ValidationException $exception) {
            Log::warning('Invitation acceptance refused.', [
                'invitation_id' => $invitation->id,
                'invited_by' => $invitation->invited_by,
                'reason' => $exception->getMessage(),
            ]);

            throw $this->cannotBeAccepted();
        }

        if (User::query()->whereRaw('lower(email) = ?', [$invitation->email])->exists()) {
            throw ValidationException::withMessages([
                'token' => __('An account with this email already exists. Log in instead.'),
            ]);
        }
    }

    private function cannotBeAccepted(): ValidationException
    {
        return ValidationException::withMessages([
            'token' => __('This invitation can no longer be accepted. Ask for a new one.'),
        ]);
    }
}
