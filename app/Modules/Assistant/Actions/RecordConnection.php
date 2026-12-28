<?php

namespace App\Modules\Assistant\Actions;

use App\Models\User;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Laravel\Passport\AuthCode;
use Laravel\Passport\Passport;

/**
 * Audits as `assistant.connection.connected` that a user allowed a Claude to
 * act for them, with the name the client gave itself.
 */
class RecordConnection
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    public function handle(AuthCode $code): void
    {
        $user = User::query()->whereKey($code->getAttribute('user_id'))->first();

        if ($user === null) {
            return;
        }

        $this->recordAudit->handle(new AuditEntry(
            event: 'assistant.connection.connected',
            subject: $user,
            subjectLabel: "{$user->name} <{$user->email}>",
            actorId: $user->id,
            context: ['client' => (string) Passport::client()->newQuery()->whereKey($code->getAttribute('client_id'))->value('name')],
        ));
    }
}
