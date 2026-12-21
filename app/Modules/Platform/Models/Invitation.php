<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use App\Modules\Platform\Database\Factories\InvitationFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An invitation to join the install (REQ-0001 A3, DES-0003 A7 "Users and
 * invitations"). The emailed token is a 40-character random string; only its
 * SHA-256 hash is stored, so a link is single use, expires after
 * `LIFETIME_DAYS` days and can be revoked.
 *
 * Invitations are created, resent, revoked and accepted only through the
 * Platform Actions `InviteUser`, `ResendInvitation`, `RevokeInvitation` and
 * `AcceptInvitation`, which apply the delegation limits (D6) and write the
 * audit log. `role_names` and `team_ids` have no foreign keys, so acceptance
 * re-checks them. Morph alias `platform.invitation` (DES-0003 A9).
 *
 * @property int $id
 * @property string $email
 * @property string|null $name
 * @property list<string> $role_names
 * @property list<int> $team_ids
 * @property int|null $primary_team_id
 * @property string $token_hash
 * @property int $invited_by
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $accepted_at
 * @property int|null $accepted_user_id
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $inviter
 * @property-read User|null $acceptedUser
 * @property-read Team|null $primaryTeam
 */
#[Fillable(['email', 'name', 'role_names', 'team_ids', 'primary_team_id'])]
#[Hidden(['token_hash'])]
#[UseFactory(InvitationFactory::class)]
class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    /**
     * How long a link stays valid (DES-0003 A7).
     */
    public const int LIFETIME_DAYS = 7;

    /**
     * The length of the emailed token (DES-0003 "Users and invitations").
     */
    public const int TOKEN_LENGTH = 40;

    /**
     * The stored form of an emailed token: its SHA-256 hash, lower-case hex.
     */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function acceptedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_user_id');
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function primaryTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'primary_team_id');
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * Neither accepted nor revoked; an open invitation may still be resent
     * or revoked, even after it expired.
     */
    public function isOpen(): bool
    {
        return ! $this->isAccepted() && ! $this->isRevoked();
    }

    /**
     * Open and not expired: the link can still be accepted.
     */
    public function canBeAccepted(): bool
    {
        return $this->isOpen() && ! $this->isExpired();
    }

    /**
     * The label the audit log shows for the invitation.
     */
    public function auditLabel(): string
    {
        return $this->email;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role_names' => 'array',
            'team_ids' => 'array',
            'primary_team_id' => 'integer',
            'invited_by' => 'integer',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'accepted_user_id' => 'integer',
            'revoked_at' => 'datetime',
        ];
    }
}
