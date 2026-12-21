<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Models\Invitation;
use App\Modules\Platform\Notifications\InvitationNotification;
use App\Modules\Platform\Policies\AccessRules;
use App\Modules\Platform\Policies\InvitationRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sends an open invitation again with a new token and a new 7-day expiry;
 * the old link stops working (DES-0003 "Users and invitations"). Audited as
 * `platform.invitation.resent`, with the previous inviter and expiry.
 *
 * An access Action (DES-0003 amendment 2026-12-14, D6): inside the
 * authorization lock the actor needs `platform.user.invite`, read fresh, and
 * an active account (D1, D8); only an Owner resends an invitation with a
 * privileged role (D2); a non-Owner only one whose roles are within their
 * grants (D3). The resender becomes the inviter (decision 4), so acceptance
 * is checked against them. Accepted and revoked invitations cannot be
 * resent, nor one without a role (sent before roles were required); the
 * roles and teams must still exist and the email must still be free. The email is sent once the outermost transaction commits.
 */
class ResendInvitation
{
    public function __construct(
        private RecordAudit $recordAudit,
        private AccessRules $accessRules,
        private InvitationRules $invitationRules,
        private Settings $settings,
    ) {}

    /**
     * @param  User  $actor  The user resending; they become the inviter
     *
     * @throws AuthorizationException when the actor is deactivated, lacks `platform.user.invite` or the invitation has a privileged role
     * @throws ValidationException when the invitation is accepted or revoked or has no role, a role is beyond the actor's grants or gone, a team cannot be joined or is not the actor's, or the email is taken
     */
    public function handle(User $actor, Invitation $invitation): Invitation
    {
        $token = Str::random(Invitation::TOKEN_LENGTH);

        $invitation = DB::transaction(function () use ($actor, $invitation, $token): Invitation {
            $this->accessRules->lock();
            $held = $this->accessRules->actor($actor, 'platform.user.invite', self::class);

            $invitation = Invitation::query()->lockForUpdate()->findOrFail($invitation->id);

            if (! $invitation->isOpen()) {
                throw ValidationException::withMessages([
                    'invitation' => $invitation->isAccepted()
                        ? __('This invitation has already been accepted.')
                        : __('This invitation has been revoked.'),
                ]);
            }

            if ($invitation->role_names === []) {
                throw ValidationException::withMessages([
                    'roles' => __('This invitation has no role. Revoke it and invite the person again with a role.'),
                ]);
            }

            $roles = $this->invitationRules->roles($invitation->role_names);

            if ($held !== null) {
                $this->accessRules->ensureCanAssign($held, $roles);
            }

            $this->invitationRules->ensureTeamsJoinable($invitation->team_ids, $invitation->primary_team_id);

            if ($held !== null) {
                $this->accessRules->ensureCanInviteIntoTeams($held, $invitation->team_ids);
            }

            $this->invitationRules->ensureEmailAvailable($invitation->email, $invitation->id);

            $before = ['invited_by' => $invitation->invited_by, 'expires_at' => $invitation->expires_at];

            $invitation->token_hash = Invitation::hashToken($token);
            $invitation->invited_by = $actor->id;
            $invitation->expires_at = now()->addDays(Invitation::LIFETIME_DAYS)->toImmutable();
            $invitation->save();

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.invitation.resent',
                subject: $invitation,
                subjectLabel: $invitation->email,
                before: $before,
                after: ['invited_by' => $invitation->invited_by, 'expires_at' => $invitation->expires_at],
                actorId: $actor->id,
            ));

            return $invitation;
        });

        DB::afterCommit(fn () => Notification::route('mail', $invitation->email)->notify(new InvitationNotification(
            token: $token,
            brandName: $this->settings->get(BrandSettings::class)->name(),
            inviterName: $actor->name,
            expiresAt: $invitation->expires_at,
        )));

        return $invitation;
    }
}
