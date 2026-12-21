<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\Invitation;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Policies\AccessRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Revokes an open invitation, so its link stops working (DES-0003 "Users
 * and invitations"). Audited as `platform.invitation.revoked`; revoking a
 * revoked invitation changes and records nothing.
 *
 * An access Action (DES-0003 amendment 2026-12-14, D6): inside the
 * authorization lock the actor needs `platform.user.invite`, read fresh, and
 * an active account (D1, D8); only an Owner revokes an invitation with a
 * privileged role (D2); a non-Owner only one whose roles are within their
 * grants (D3). Roles deleted since the invitation was sent are ignored. An
 * accepted invitation cannot be revoked; deactivate the user instead.
 */
class RevokeInvitation
{
    public function __construct(
        private RecordAudit $recordAudit,
        private AccessRules $accessRules,
    ) {}

    /**
     * @param  User  $actor  The user revoking the invitation
     *
     * @throws AuthorizationException when the actor is deactivated, lacks `platform.user.invite` or the invitation has a privileged role
     * @throws ValidationException when the invitation was accepted or a role is beyond the actor's grants
     */
    public function handle(User $actor, Invitation $invitation): void
    {
        DB::transaction(function () use ($actor, $invitation): void {
            $this->accessRules->lock();
            $held = $this->accessRules->actor($actor, 'platform.user.invite', self::class);

            $invitation = Invitation::query()->lockForUpdate()->findOrFail($invitation->id);

            if ($invitation->isAccepted()) {
                throw ValidationException::withMessages([
                    'invitation' => __('This invitation has already been accepted.'),
                ]);
            }

            if ($invitation->isRevoked()) {
                return;
            }

            if ($held !== null) {
                $this->accessRules->ensureCanAssign($held, Role::query()
                    ->where('guard_name', config('auth.defaults.guard'))
                    ->whereIn('name', $invitation->role_names)
                    ->get());
            }

            $invitation->revoked_at = now()->toImmutable();
            $invitation->save();

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.invitation.revoked',
                subject: $invitation,
                subjectLabel: $invitation->email,
                before: ['revoked_at' => null],
                after: ['revoked_at' => $invitation->revoked_at],
                actorId: $actor->id,
            ));
        });
    }
}
