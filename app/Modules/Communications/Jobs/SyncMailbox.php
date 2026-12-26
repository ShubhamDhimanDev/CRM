<?php

namespace App\Modules\Communications\Jobs;

use App\Modules\Communications\Actions\ReadMailbox;
use App\Modules\Communications\Contracts\MailboxFailed;
use App\Modules\Communications\Models\Mailbox;
use App\Modules\Communications\Queries\MailboxProviders;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;

/**
 * Reads one page of what is new in a mailbox and queues itself again while
 * there is more (DES-0012 "Reading"). One at a time per mailbox.
 *
 * It does not retry: the next run, at most two minutes later, goes on from
 * the same place. When the provider asks to wait, or fails, the mailbox is
 * left alone for a while, longer each time.
 */
class SyncMailbox implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /**
     * Below `retry_after` of the queue connection.
     */
    public int $timeout = 80;

    public int $uniqueFor = 600;

    private const int NEXT_PAGE_SECONDS = 2;

    private const int FIRST_PAUSE = 60;

    private const int LONGEST_PAUSE = 3600;

    public function __construct(public int $mailboxId)
    {
        $this->onQueue(QueueName::Integrations->value);
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->mailboxId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("mailbox:{$this->mailboxId}"))->dontRelease()->expireAfter($this->timeout + 10)];
    }

    public function handle(MailboxProviders $providers, ReadMailbox $readMailbox): void
    {
        $mailbox = Mailbox::query()->with('user')->find($this->mailboxId);
        $provider = $mailbox === null ? null : $providers->working($mailbox);

        if ($mailbox === null || $provider === null || Cache::has($this->pauseKey())) {
            return;
        }

        try {
            $hasMore = $readMailbox->handle($mailbox, $provider);
        } catch (MailboxFailed $exception) {
            $this->pause($exception->retryAfter);

            if (! $exception->canRetry) {
                throw $exception;
            }

            return;
        }

        Cache::forget($this->failuresKey());

        if ($hasMore) {
            // After this job has let go of its lock.
            self::dispatch($this->mailboxId)->delay(self::NEXT_PAGE_SECONDS);
        }
    }

    private function pause(?int $seconds): void
    {
        $failures = Cache::integer($this->failuresKey(), 0) + 1;
        Cache::put($this->failuresKey(), $failures, now()->addDay());

        $growing = min(self::FIRST_PAUSE * 2 ** min($failures - 1, 10), self::LONGEST_PAUSE);
        Cache::put($this->pauseKey(), true, max($seconds ?? 0, $growing));
    }

    private function pauseKey(): string
    {
        return "communications:mailbox:{$this->mailboxId}:pause";
    }

    private function failuresKey(): string
    {
        return "communications:mailbox:{$this->mailboxId}:failures";
    }
}
