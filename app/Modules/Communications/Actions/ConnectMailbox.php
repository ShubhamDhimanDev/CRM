<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Communications\Enums\MailboxStatus;
use App\Modules\Communications\Jobs\SyncMailbox;
use App\Modules\Communications\Models\Mailbox;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Starts reading and sending with a user's mailbox once its adapter has
 * stored the sign-in (DES-0012 "Connecting"). Call it in the transaction
 * that stores the sign-in, so a refusal undoes both.
 *
 * The first reading starts at this moment (question 2). The same address
 * again goes on where it stopped. Another address is a new
 * mailbox; the one before is disconnected. The caller authorises
 * `communications.mailbox.connect`, and only for the user themself.
 */
class ConnectMailbox
{
    public const string PERMISSION = 'communications.mailbox.connect';

    public function __construct(
        private readonly DisconnectMailbox $disconnectMailbox,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @throws ValidationException when another user has connected the address
     */
    public function handle(User $user, string $provider, string $address): Mailbox
    {
        $address = mb_strtolower(trim($address));

        return DB::transaction(function () use ($user, $provider, $address): Mailbox {
            $others = Mailbox::query()
                ->where('status', MailboxStatus::Active)
                ->where(fn ($query) => $query->where('address', $address)->orWhere('user_id', $user->id))
                ->lockForUpdate()
                ->get();

            foreach ($others as $other) {
                if ($other->user_id !== $user->id) {
                    throw ValidationException::withMessages(['mailbox' => __('Another user has connected this mailbox already.')]);
                }

                if ($other->address !== $address) {
                    $this->disconnectMailbox->handle($other, $user);
                }
            }

            $mailbox = Mailbox::query()->firstOrNew(['user_id' => $user->id, 'address' => $address]);
            $wasActive = $mailbox->exists && $mailbox->isActive();

            $mailbox->fill(['provider' => $provider, 'status' => MailboxStatus::Active]);

            $mailbox->connected_at ??= CarbonImmutable::now()->startOfSecond();
            $mailbox->save();

            SyncMailbox::dispatch($mailbox->id);

            if (! $wasActive) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'communications.mailbox.connected',
                    subject: $mailbox,
                    subjectLabel: $address,
                    after: ['address' => $address, 'provider' => $provider],
                    actorId: $user->id,
                ));
            }

            return $mailbox;
        });
    }
}
