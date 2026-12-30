<?php

namespace App\Modules\Accounting\Actions;

use App\Modules\Accounting\Contracts\AccountingUnavailable;
use App\Modules\Accounting\Data\Settings\AccountingSyncSettings;
use App\Modules\Accounting\Models\AccountingInvoice;
use App\Modules\Accounting\Queries\AccountingState;
use App\Modules\Accounting\Queries\InvoicesToSync;
use App\Modules\Platform\Contracts\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Sends what is due to the accounting system, one invoice after another
 * (DES-0035 A3). Never twice at the same time, because two runs could create
 * the same record twice. It stops after a while, and when the system cannot
 * be reached; what is left is found again by the next run.
 */
class SyncInvoices
{
    public const string LOCK = 'accounting:sync';

    /**
     * Longer than a job may run.
     */
    private const int LOCK_SECONDS = 300;

    private const int BATCH = 50;

    /**
     * No new invoice is started after this many seconds.
     */
    private const int SECONDS = 25;

    public function __construct(
        private readonly AccountingState $state,
        private readonly InvoicesToSync $invoicesToSync,
        private readonly SyncInvoice $syncInvoice,
        private readonly AlertSyncProblems $alertSyncProblems,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  CarbonImmutable|null  $problemsBefore  Also tries again what had a problem when somebody asked for it, at this time
     * @return int|null Seconds after which to go on; null when nothing is left, or only the next regular run can help
     */
    public function handle(?CarbonImmutable $problemsBefore = null): ?int
    {
        return Cache::lock(self::LOCK, self::LOCK_SECONDS)->get(fn (): ?int => $this->run($problemsBefore)) ?: null;
    }

    private function run(?CarbonImmutable $problemsBefore): ?int
    {
        $system = $this->state->activeSystem();
        $organisation = $system?->organisation();
        $from = $this->settings->get(AccountingSyncSettings::class)->sync_from;

        if ($system === null || $organisation === null || $from === null) {
            return null;
        }

        $due = $this->invoicesToSync->query($system, $organisation, $from, $problemsBefore !== null, $problemsBefore)->limit(self::BATCH)->get();
        $known = AccountingInvoice::query()->whereIn('invoice_id', $due->modelKeys())->get()->keyBy('invoice_id');
        $end = CarbonImmutable::now()->addSeconds(self::SECONDS);
        $problems = [];
        $goOnAfter = $due->count() === self::BATCH ? 1 : null;

        foreach ($due as $invoice) {
            if (CarbonImmutable::now()->greaterThan($end)) {
                $goOnAfter = 1;

                break;
            }

            try {
                $result = $this->syncInvoice->handle($system, $organisation, $invoice);
            } catch (AccountingUnavailable $exception) {
                $goOnAfter = $exception->retryAfter;

                break;
            }

            if ($result->status->isProblem() && $known->get($invoice->id)?->status !== $result->status) {
                $problems[] = $result;
            }
        }

        $this->alertSyncProblems->handle($system, $problems);

        return $goOnAfter;
    }
}
