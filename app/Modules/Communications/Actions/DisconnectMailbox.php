<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Communications\Enums\MailboxStatus;
use App\Modules\Communications\Events\MailboxDisconnected;
use App\Modules\Communications\Models\Mailbox;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;

/**
 * Stops reading and sending with a mailbox (DES-0012 "Disconnecting"). Its
 * logged emails stay. The sign-in is the adapter's to forget.
 */
class DisconnectMailbox
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    /**
     * @param  User|null  $actor  Null when the provider refused the sign-in or the system does it
     * @return bool Whether it was connected
     */
    public function handle(Mailbox $mailbox, ?User $actor): bool
    {
        return DB::transaction(function () use ($mailbox, $actor): bool {
            $mailbox = Mailbox::query()->lockForUpdate()->findOrFail($mailbox->id);

            if (! $mailbox->isActive()) {
                return false;
            }

            $mailbox->update(['status' => MailboxStatus::Disconnected]);

            $this->recordAudit->handle(new AuditEntry(
                event: 'communications.mailbox.disconnected',
                subject: $mailbox,
                subjectLabel: $mailbox->address,
                before: ['status' => MailboxStatus::Active],
                after: ['status' => MailboxStatus::Disconnected],
                actorId: $actor?->id,
            ));

            DB::afterCommit(fn () => MailboxDisconnected::dispatch($mailbox->id, $mailbox->user_id, $actor?->id));

            return true;
        });
    }

    /**
     * The mailbox a user has connected at a provider, if any.
     */
    public function ofUser(int $userId, string $provider, ?User $actor): bool
    {
        $mailbox = Mailbox::query()
            ->where('user_id', $userId)
            ->where('provider', $provider)
            ->where('status', MailboxStatus::Active)
            ->first();

        return $mailbox !== null && $this->handle($mailbox, $actor);
    }
}
