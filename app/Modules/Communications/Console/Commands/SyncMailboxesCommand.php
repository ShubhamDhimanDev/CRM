<?php

namespace App\Modules\Communications\Console\Commands;

use App\Modules\Communications\Contracts\MailboxProvider;
use App\Modules\Communications\Enums\MailboxStatus;
use App\Modules\Communications\Jobs\SyncMailbox;
use App\Modules\Communications\Models\Mailbox;
use App\Modules\Communications\Queries\MailboxProviders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Queues the reading of every connected mailbox (DES-0012 E5); scheduled
 * every two minutes.
 */
#[Signature('communications:sync-mailboxes')]
#[Description('Read new emails from the connected mailboxes')]
class SyncMailboxesCommand extends Command
{
    public function handle(MailboxProviders $providers): int
    {
        $keys = array_map(fn (MailboxProvider $provider): string => $provider->key(), $providers->available());
        $queued = 0;

        foreach (Mailbox::query()->select('id')->where('status', MailboxStatus::Active)->whereIn('provider', $keys)->lazyById() as $mailbox) {
            SyncMailbox::dispatch($mailbox->id);
            $queued++;
        }

        $this->components->info("{$queued} mailboxes queued.");

        return self::SUCCESS;
    }
}
