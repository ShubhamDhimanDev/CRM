<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Policies\AccessRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Decides whether the users of a role must sign in with a second factor
 * (DES-0003 "2FA per role", TASK-0141). Only an active Owner may, read fresh
 * inside the authorization lock. Audited as
 * `platform.role.two_factor_changed`.
 */
class SetRoleTwoFactor
{
    public function __construct(
        private readonly RecordAudit $recordAudit,
        private readonly AccessRules $accessRules,
    ) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work
     *
     * @throws AuthorizationException when the actor is not an active Owner
     */
    public function handle(?User $actor, Role $role, bool $isRequired): Role
    {
        return DB::transaction(function () use ($actor, $role, $isRequired): Role {
            $this->accessRules->lock();
            $held = $this->accessRules->actor($actor, 'platform.role.update', self::class);

            if ($held !== null && ! $held->isOwner) {
                throw new AuthorizationException(__('Only an Owner decides which roles require two-factor login.'));
            }

            $role->refresh();

            if ($role->requires_two_factor === $isRequired) {
                return $role;
            }

            $role->update(['requires_two_factor' => $isRequired]);

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.role.two_factor_changed',
                subject: $role,
                subjectLabel: $role->label,
                before: ['requires_two_factor' => ! $isRequired],
                after: ['requires_two_factor' => $isRequired],
                actorId: $actor?->id,
            ));

            return $role;
        });
    }
}
