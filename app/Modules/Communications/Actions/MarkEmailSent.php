<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Communications\Data\SentEmail;
use App\Modules\Communications\Enums\EmailStatus;
use App\Modules\Communications\Jobs\SyncMailbox;
use App\Modules\Communications\Models\Email;
use Illuminate\Support\Facades\DB;

/**
 * The provider took an email. The mailbox is read right after, which brings
 * its headers and lets go of the files kept here (`StoreEmail`).
 */
class MarkEmailSent
{
    public function __construct(private readonly StoreEmail $storeEmail) {}

    public function handle(Email $email, SentEmail $sent): void
    {
        DB::transaction(function () use ($email, $sent): void {
            $email->update([
                'status' => EmailStatus::Sent,
                'error' => null,
                'attempted_at' => null,
                'provider_message_id' => $sent->id,
            ]);

            $this->storeEmail->nameThread($email->thread, $sent->threadId);
        });

        SyncMailbox::dispatch($email->mailbox_id);
    }
}
