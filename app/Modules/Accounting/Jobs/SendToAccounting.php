<?php

namespace App\Modules\Accounting\Jobs;

use App\Modules\Accounting\Actions\SyncInvoices;
use App\Modules\Platform\Enums\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Runs the sync, every five minutes and when somebody asks, and goes on by
 * itself while there is more (DES-0035 A3). It is not tried again when it
 * fails: the next run finds what is left.
 */
class SendToAccounting implements ShouldQueue
{
    use Queueable;

    /**
     * Below the `retry_after` of the queue.
     */
    public int $timeout = 85;

    public int $tries = 1;

    /**
     * @param  CarbonImmutable|null  $problemsBefore  When somebody asked to try problems again
     */
    public function __construct(public ?CarbonImmutable $problemsBefore = null)
    {
        $this->onQueue(QueueName::Integrations->value);
    }

    public function handle(SyncInvoices $syncInvoices): void
    {
        $goOnAfter = $syncInvoices->handle($this->problemsBefore);

        if ($goOnAfter !== null) {
            self::dispatch($this->problemsBefore)->delay($goOnAfter);
        }
    }
}
