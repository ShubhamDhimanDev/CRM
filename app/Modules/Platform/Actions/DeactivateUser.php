<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Events\UserDeactivated;
use App\Modules\Platform\Policies\AccessRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Deactivates a user (DES-0003 "Users and invitations", A6: users are
 * deactivated, never deleted). A deactivated user cannot sign in and changes
 * nothing (D1). Audited as `platform.user.deactivated`; deactivating a
 * deactivated user changes and records nothing.
 *
 * Every device is signed out for good, so a lost one does not get back in
 * after a reactivation: the remember-me token is replaced and the user's
 * stored sessions are deleted. Only the `database` session driver can find a
 * user's sessions; with another driver `EnsureUserIsActive` ends each one on
 * its next request while the user is deactivated.
 *
 * An access Action (DES-0003 amendment 2026-12-14): inside the authorization
 * lock the actor needs `platform.user.update`, read fresh, and an active
 * account (D1, D8); nobody deactivates themselves (D4); only an Owner
 * deactivates a user holding a privileged role (D2); a non-Owner only users
 * whose roles are within their grants (D3). The last active Owner cannot be
 * deactivated. The authorization version is bumped (A10).
 */
class DeactivateUser
{
    public function __construct(
        private RecordAudit $recordAudit,
        private RefreshAuthorization $refreshAuthorization,
        private AccessRules $accessRules,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work such as an operator command
     *
     * @throws AuthorizationException when the actor deactivates themselves or the delegation limits refuse the change
     * @throws ValidationException when the user is the last active Owner
     */
    public function handle(?User $actor, User $user): void
    {
        if ($actor !== null && $actor->is($user)) {
            throw new AuthorizationException(__('You cannot deactivate your own account.'));
        }

        DB::transaction(function () use ($actor, $user): void {
            $this->accessRules->lock();
            $held = $this->accessRules->actor($actor, 'platform.user.update', self::class);
            $user->refresh();

            if ($held !== null) {
                $this->accessRules->ensureCanManageUser($held, $user, 'You cannot deactivate your own account.');
            }

            if ($user->deactivated_at !== null) {
                return;
            }

            if ($this->accessRules->holdsOwnerRole($user) && ! $this->accessRules->hasAnotherActiveOwner($user)) {
                throw ValidationException::withMessages([
                    'user' => __('The last active Owner cannot be deactivated.'),
                ]);
            }

            $user->forceFill([
                'deactivated_at' => now(),
                'remember_token' => Str::random(60),
            ])->save();
            $this->deleteSessions($user);

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.user.deactivated',
                subject: $user,
                subjectLabel: "{$user->name} <{$user->email}>",
                before: ['deactivated_at' => null],
                after: ['deactivated_at' => $user->deactivated_at],
                actorId: $actor?->id,
            ));

            $this->refreshAuthorization->handle();

            DB::afterCommit(fn () => UserDeactivated::dispatch($user->id, $actor?->id));
        });
    }

    /**
     * Deletes the user's rows in the session table, when sessions are stored
     * in the database.
     */
    private function deleteSessions(User $user): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::connection(config('session.connection'))
            ->table(config('session.table'))
            ->where('user_id', $user->id)
            ->delete();
    }
}
