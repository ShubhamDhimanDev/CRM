<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Communications\Contracts\MailboxFailed;
use App\Modules\Communications\Contracts\MailboxProvider;
use App\Modules\Communications\Data\MailboxPage;
use App\Modules\Communications\Models\Mailbox;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Reads what is new in a mailbox, one page at a time (DES-0012 "Reading").
 *
 * The cursor moves on only once a page is stored, so whatever stops halfway
 * is read again; `StoreEmail` stores nothing twice. When the provider no
 * longer knows the cursor, a new one is taken first and then everything
 * since a day before the last reading is looked at again.
 */
class ReadMailbox
{
    /**
     * For an email that cannot be stored.
     */
    private const int TRIES = 3;

    public function __construct(private readonly StoreEmail $storeEmail) {}

    /**
     * @return bool Whether there is more to read
     *
     * @throws MailboxFailed
     */
    public function handle(Mailbox $mailbox, MailboxProvider $provider): bool
    {
        if ($mailbox->catch_up_from !== null) {
            return $this->catchUp($mailbox, $provider, $mailbox->catch_up_from);
        }

        $startedAt = CarbonImmutable::now()->startOfSecond();
        $changes = $mailbox->sync_cursor === null ? null : $provider->changes($mailbox->user_id, $mailbox->sync_cursor);

        if ($changes === null) {
            $from = ($mailbox->synced_at ?? $mailbox->connected_at)->subDay();

            $mailbox->update([
                'sync_cursor' => $provider->position($mailbox->user_id),
                'catch_up_from' => $from->max($mailbox->connected_at),
                'catch_up_page' => null,
            ]);

            return true;
        }

        $this->store($mailbox, $provider, $changes->ids);

        $mailbox->update([
            'sync_cursor' => $changes->cursor,
            ...($changes->hasMore ? [] : ['synced_at' => $startedAt]),
        ]);

        return $changes->hasMore;
    }

    private function catchUp(Mailbox $mailbox, MailboxProvider $provider, CarbonImmutable $from): bool
    {
        $page = $this->pageSince($mailbox, $provider, $from);

        $this->store($mailbox, $provider, $page->ids);

        $mailbox->update($page->nextPage === null
            ? ['catch_up_from' => null, 'catch_up_page' => null]
            : ['catch_up_page' => $page->nextPage]);

        return true;
    }

    /**
     * From the first page again when the provider no longer knows the page.
     */
    private function pageSince(Mailbox $mailbox, MailboxProvider $provider, CarbonImmutable $from): MailboxPage
    {
        try {
            return $provider->since($mailbox->user_id, $from, $mailbox->catch_up_page);
        } catch (MailboxFailed $exception) {
            if ($exception->canRetry || $mailbox->catch_up_page === null) {
                throw $exception;
            }

            return $provider->since($mailbox->user_id, $from);
        }
    }

    /**
     * @param  list<string>  $ids
     */
    private function store(Mailbox $mailbox, MailboxProvider $provider, array $ids): void
    {
        foreach (array_unique($ids) as $id) {
            try {
                $this->storeEmail->handle($mailbox, $provider, $id);
            } catch (MailboxFailed $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                $this->passOver($mailbox, $id, $exception);
            }
        }
    }

    /**
     * One email that cannot be stored must not hold up the mailbox for ever:
     * it is tried again twice and then left out.
     *
     * @throws Throwable
     */
    private function passOver(Mailbox $mailbox, string $id, Throwable $exception): void
    {
        $key = "communications:mailbox:{$mailbox->id}:email:{$id}";
        Cache::add($key, 0, now()->addDay());

        if (Cache::increment($key) < self::TRIES) {
            throw $exception;
        }

        report($exception);
    }
}
