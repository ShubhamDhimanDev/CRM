<?php

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalogue\Actions\MoveStockForDocument;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Takes the products of an issued invoice off the stock (DES-0027), once.
 */
class TakeStockOfIssuedInvoice implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(private readonly MoveStockForDocument $moveStock) {}

    public function handle(InvoiceIssued $event): void
    {
        $invoice = Invoice::query()->with('lines')->find($event->invoiceId);

        if ($invoice === null || $invoice->status === InvoiceStatus::Void) {
            return;
        }

        $lines = [];

        foreach ($invoice->lines as $line) {
            $lines[] = ['itemId' => $line->catalogue_item_id, 'quantity' => $line->quantity];
        }

        $this->moveStock->take($invoice, $lines, (string) $invoice->number, $event->actorId);
    }
}
