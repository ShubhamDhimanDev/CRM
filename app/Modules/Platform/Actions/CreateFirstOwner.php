<?php

namespace App\Modules\Platform\Actions;

use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Policies\AccessRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Creates the install's first Owner (DES-0006 `crm:install` step 8,
 * REQ-0001 A3): a verified user holding the `owner` role. Only `crm:install`
 * calls it; every later user arrives by invitation (TASK-0020).
 *
 * The email is stored in lower case, because sign-in lower-cases what is
 * typed (`fortify.lowercase_usernames`).
 *
 * Without a password the account gets a random one nobody knows, and the
 * installer prints a one-time set-password link instead (P8). The role is
 * given through `UpdateUserRoles` with a null actor, and the creation is
 * audited as `platform.user.created`.
 *
 * The authorization lock is taken before looking for an existing Owner, so
 * two runs at once cannot both create one (REV-0015 finding 1).
 */
class CreateFirstOwner
{
    use ProfileValidationRules;

    public function __construct(
        private readonly UpdateUserRoles $updateUserRoles,
        private readonly RecordAudit $recordAudit,
        private readonly AccessRules $accessRules,
    ) {}

    /**
     * The active Owner, if the install has one.
     */
    public function activeOwner(): ?User
    {
        return User::query()
            ->whereNull('deactivated_at')
            ->whereHas('roles', fn (Builder $roles) => $roles->where('name', DefaultRole::Owner->value))
            ->orderBy('id')
            ->first();
    }

    /**
     * @param  string|null  $password  Null to leave the password to a set-password link
     *
     * @throws ValidationException when the name, email or password is invalid or the email is taken
     * @throws LogicException when the install already has an active Owner
     */
    public function handle(string $name, string $email, ?string $password = null): User
    {
        $email = mb_strtolower(trim($email));
        $values = ['name' => $name, 'email' => $email, 'password' => $password];

        Validator::make($values, [
            ...$this->profileRules(),
            'password' => ['nullable', 'string', Password::default()],
        ])->validate();

        return DB::transaction(function () use ($name, $email, $password): User {
            $this->accessRules->lock();

            if ($this->activeOwner() !== null) {
                throw new LogicException('The install already has an active Owner.');
            }

            $user = new User([
                'name' => $name,
                'email' => $email,
                'password' => $password ?? Str::password(64),
            ]);
            $user->forceFill(['email_verified_at' => CarbonImmutable::now()])->save();

            $this->updateUserRoles->handle(null, $user, [DefaultRole::Owner->value]);

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.user.created',
                subject: $user,
                subjectLabel: "{$user->name} <{$user->email}>",
                after: ['name' => $user->name, 'email' => $user->email, 'roles' => [DefaultRole::Owner->value]],
                context: ['first_owner' => true],
            ));

            return $user;
        });
    }
}
