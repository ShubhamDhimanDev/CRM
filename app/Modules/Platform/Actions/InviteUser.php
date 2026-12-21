<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\InvitationData;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Models\Invitation;
use App\Modules\Platform\Notifications\InvitationNotification;
use App\Modules\Platform\Policies\AccessRules;
use App\Modules\Platform\Policies\InvitationRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Invites a person by email with roles and teams (REQ-0001 A3, DES-0003
 * "Users and invitations", A7). Audited as `platform.invitation.sent`.
 *
 * An access Action (DES-0003 amendment 2026-12-14): inside the authorization
 * lock the actor needs `platform.user.invite`, read fresh, and an active
 * account (D1, D8); only an Owner invites with a privileged role (D2); a
 * non-Owner invites only with roles within their own grants (D3, D6) and
 * into their own teams and sub-teams (D9). At least one role is needed. The
 * email must not belong to a user or another open invitation; the teams
 * must be active. A 40-character random token is emailed once the outermost
 * transaction commits and only its SHA-256 hash is stored; the link expires
 * after 7 days.
 */
class InviteUser
{
    public function __construct(
        private RecordAudit $recordAudit,
        private AccessRules $accessRules,
        private InvitationRules $invitationRules,
        private Settings $settings,
    ) {}

    /**
     * @param  User  $actor  The user sending the invitation; they become its inviter
     *
     * @throws AuthorizationException when the actor is deactivated, lacks `platform.user.invite` or invites with a privileged role
     * @throws ValidationException when a field is invalid, no role is given, the email is taken, a role is beyond the actor's grants, or a team cannot be joined or is not the actor's
     */
    public function handle(User $actor, InvitationData $data): Invitation
    {
        $data = $this->normalised($data);

        Validator::make([
            'email' => $data->email,
            'name' => $data->name,
            'roles' => $data->roleNames,
        ], [
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'roles' => ['required', 'array'],
        ], [
            'roles.required' => __('Choose at least one role.'),
        ])->validate();

        $token = Str::random(Invitation::TOKEN_LENGTH);

        $invitation = DB::transaction(function () use ($actor, $data, $token): Invitation {
            $this->accessRules->lock();
            $held = $this->accessRules->actor($actor, 'platform.user.invite', self::class);

            $roles = $this->invitationRules->roles($data->roleNames);

            if ($held !== null) {
                $this->accessRules->ensureCanAssign($held, $roles);
            }

            $this->invitationRules->ensureTeamsJoinable($data->teamIds, $data->primaryTeamId);

            if ($held !== null) {
                $this->accessRules->ensureCanInviteIntoTeams($held, $data->teamIds);
            }

            $this->invitationRules->ensureEmailAvailable($data->email);

            $invitation = new Invitation([
                'email' => $data->email,
                'name' => $data->name,
                'role_names' => $roles->pluck('name')->all(),
                'team_ids' => $data->teamIds,
                'primary_team_id' => $data->primaryTeamId,
            ]);
            $invitation->token_hash = Invitation::hashToken($token);
            $invitation->invited_by = $actor->id;
            $invitation->expires_at = now()->addDays(Invitation::LIFETIME_DAYS)->toImmutable();
            $invitation->save();

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.invitation.sent',
                subject: $invitation,
                subjectLabel: $invitation->email,
                after: [
                    'email' => $invitation->email,
                    'name' => $invitation->name,
                    'roles' => $invitation->role_names,
                    'teams' => $invitation->team_ids,
                    'primary_team_id' => $invitation->primary_team_id,
                    'expires_at' => $invitation->expires_at,
                ],
                actorId: $actor->id,
            ));

            return $invitation;
        });

        DB::afterCommit(fn () => $this->send($invitation, $token, $actor));

        return $invitation;
    }

    /**
     * Queues the invitation email to the invited address.
     */
    private function send(Invitation $invitation, string $token, User $inviter): void
    {
        Notification::route('mail', $invitation->email)->notify(new InvitationNotification(
            token: $token,
            brandName: $this->settings->get(BrandSettings::class)->name(),
            inviterName: $inviter->name,
            expiresAt: $invitation->expires_at,
        ));
    }

    /**
     * Trims and lower-cases the email (stored lower-cased, DES-0003
     * "Invitations"), trims the name and sorts the team ids.
     */
    private function normalised(InvitationData $data): InvitationData
    {
        $name = $data->name === null ? null : trim($data->name);
        $teamIds = array_values(array_unique($data->teamIds));
        sort($teamIds);

        return new InvitationData(
            email: mb_strtolower(trim($data->email)),
            name: $name === '' ? null : $name,
            roleNames: array_values(array_unique($data->roleNames)),
            teamIds: $teamIds,
            primaryTeamId: $data->primaryTeamId,
        );
    }
}
