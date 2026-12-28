<?php

namespace App\Modules\Assistant\Actions;

use App\Models\User;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

/**
 * Ends the access of a user's connected Claude, at once and for good: one
 * connection, or all of them. Audited as `assistant.connection.disconnected`
 * when there was one.
 */
class DisconnectAssistant
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    /**
     * @param  User|null  $actor  The user making the change; null for the system
     * @param  string|null  $clientId  The connection to end; null for every one
     */
    public function handle(?User $actor, User $user, ?string $clientId = null): bool
    {
        return DB::transaction(function () use ($actor, $user, $clientId): bool {
            $tokens = Passport::token()->newQuery()
                ->where('user_id', $user->id)
                ->when($clientId !== null, fn ($query) => $query->where('client_id', $clientId))
                ->pluck('id');

            Passport::authCode()->newQuery()
                ->where('user_id', $user->id)
                ->when($clientId !== null, fn ($query) => $query->where('client_id', $clientId))
                ->update(['revoked' => true]);

            $revoked = Passport::refreshToken()->newQuery()->whereIn('access_token_id', $tokens)->where('revoked', false)->update(['revoked' => true])
                + Passport::token()->newQuery()->whereKey($tokens)->where('revoked', false)->update(['revoked' => true]);

            if ($revoked === 0) {
                return false;
            }

            $this->recordAudit->handle(new AuditEntry(
                event: 'assistant.connection.disconnected',
                subject: $user,
                subjectLabel: "{$user->name} <{$user->email}>",
                actorId: $actor?->id,
            ));

            return true;
        });
    }
}
