<?php

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Events\InvoiceVoided;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalogue\Actions\MoveStockForDocument;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Puts back what `TakeStockOfIssuedInvoice` took for an invoice that was
 * voided (DES-0027).
 */
class ReturnStockOfVoidedInvoice implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(private readonly MoveStockForDocument $moveStock) {}

    public function handle(InvoiceVoided $event): void
    {
        $invoice = Invoice::query()->find($event->invoiceId);

        if ($invoice !== null) {
            $this->moveStock->giveBack($invoice, (string) $invoice->number, $event->actorId);
        }
    }
}
