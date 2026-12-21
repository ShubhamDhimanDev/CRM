<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Policies\AccessRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Reactivates a deactivated user, so they can sign in again with their old
 * roles and teams (DES-0003 "Users and invitations"). Audited as
 * `platform.user.reactivated`; reactivating an active user changes and
 * records nothing.
 *
 * An access Action (DES-0003 amendment 2026-12-14): inside the authorization
 * lock the actor needs `platform.user.update`, read fresh, and an active
 * account (D1, D8); only an Owner reactivates a user holding a privileged
 * role (D2); a non-Owner only users whose roles are within their grants
 * (D3). The authorization version is bumped (A10).
 */
class ReactivateUser
{
    public function __construct(
        private RecordAudit $recordAudit,
        private RefreshAuthorization $refreshAuthorization,
        private AccessRules $accessRules,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work such as an operator command
     *
     * @throws AuthorizationException when the delegation limits refuse the change
     */
    public function handle(?User $actor, User $user): void
    {
        DB::transaction(function () use ($actor, $user): void {
            $this->accessRules->lock();
            $held = $this->accessRules->actor($actor, 'platform.user.update', self::class);
            $user->refresh();

            if ($held !== null) {
                $this->accessRules->ensureCanManageUser($held, $user, 'You cannot reactivate your own account.');
            }

            if ($user->deactivated_at === null) {
                return;
            }

            $before = ['deactivated_at' => $user->deactivated_at];

            $user->deactivated_at = null;
            $user->save();

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.user.reactivated',
                subject: $user,
                subjectLabel: "{$user->name} <{$user->email}>",
                before: $before,
                after: ['deactivated_at' => null],
                actorId: $actor?->id,
            ));

            $this->refreshAuthorization->handle();
        });
    }
}
