<?php

namespace App\Modules\Accounting\Queries;

use App\Modules\Accounting\Contracts\AccountingSystem;
use App\Modules\Accounting\Data\AccountingOrganisation;
use App\Modules\Accounting\Enums\SyncStatus;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/**
 * The invoices whose books may be out of date (DES-0035 A3): never sent to
 * this organisation, changed since the last look, or not finished then. Every
 * payment, credit note and refund also changes the invoice itself.
 *
 * One that was refused is tried again after a day, or at once when a person
 * asks. The one looked at longest ago comes first, so one that always fails
 * does not hold up the others.
 */
class InvoicesToSync
{
    private const int RETRY_HOURS = 24;

    /**
     * @param  string  $from  `Y-m-d`; what was issued before is left alone
     * @param  bool  $withProblems  Also those that were refused or need a look
     * @param  CarbonImmutable|null  $before  With problems: only those not looked at since
     * @return Builder<Invoice>
     */
    public function query(AccountingSystem $system, AccountingOrganisation $organisation, string $from, bool $withProblems = false, ?CarbonImmutable $before = null): Builder
    {
        return Invoice::query()
            ->select('invoices.*')
            ->leftJoin('accounting_invoices as sync', fn (JoinClause $join): JoinClause => $join
                ->on('sync.invoice_id', '=', 'invoices.id')
                ->where('sync.system', $system->key())
                ->where('sync.organisation_id', $organisation->id))
            ->whereNotIn('invoices.status', [InvoiceStatus::Draft, InvoiceStatus::Discarded])
            ->where('invoices.issue_date', '>=', $from)
            ->where(fn (Builder $due): Builder => $due
                // A void invoice that was never sent has no place in the books.
                ->where(fn (Builder $new): Builder => $new->whereNull('sync.id')->where('invoices.status', '!=', InvoiceStatus::Void))
                ->orWhere(fn (Builder $known): Builder => $known->whereNotNull('sync.id')->where(fn (Builder $again): Builder => $again
                    ->whereColumn('invoices.updated_at', '>=', 'sync.checked_at')
                    ->orWhere('sync.status', SyncStatus::Waiting)
                    ->orWhere(fn (Builder $failed): Builder => $failed
                        ->where('sync.status', SyncStatus::Failed)
                        ->where('sync.checked_at', '<', CarbonImmutable::now()->subHours(self::RETRY_HOURS)))
                    ->when($withProblems, fn (Builder $all): Builder => $all->orWhere(fn (Builder $problem): Builder => $problem
                        ->whereIn('sync.status', [SyncStatus::Failed, SyncStatus::Attention])
                        ->where('sync.checked_at', '<=', $before ?? CarbonImmutable::now()))))))
            ->orderByRaw('sync.checked_at is not null')
            ->orderBy('sync.checked_at')
            ->orderBy('invoices.id');
    }
}
