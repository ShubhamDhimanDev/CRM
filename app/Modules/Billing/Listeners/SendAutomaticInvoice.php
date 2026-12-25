<?php

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Actions\AlertInvoiceToReview;
use App\Modules\Billing\Actions\SendInvoice;
use App\Modules\Billing\Data\Settings\InvoicingSettings;
use App\Modules\Billing\Enums\InvoiceAutoMode;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Sends an invoice the CRM made and issued by itself, when the settings say
 * so (DES-0011 V2, `issue_and_send`). When that does not work accounts hears
 * of it. An invoice a person issued is sent by a person.
 */
class SendAutomaticInvoice implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(
        private readonly SendInvoice $sendInvoice,
        private readonly AlertInvoiceToReview $alertInvoiceToReview,
        private readonly Settings $settings,
    ) {}

    public function handle(InvoiceIssued $event): void
    {
        $invoice = $this->unsent($event);

        if ($invoice === null || $this->settings->get(InvoicingSettings::class)->auto_mode !== InvoiceAutoMode::IssueAndSend) {
            return;
        }

        $message = $this->sendInvoice->handle(null, $invoice, idempotencyKey: "billing.invoice_sent:invoice:{$invoice->id}")->message;

        if ($message->status === MessageStatus::Skipped) {
            $this->alertInvoiceToReview->notSent($invoice, $message->error);
        }
    }

    /**
     * After the last try: nobody would notice that it was not sent.
     */
    public function failed(InvoiceIssued $event): void
    {
        $invoice = $this->unsent($event);

        if ($invoice !== null) {
            $this->alertInvoiceToReview->notSent($invoice);
        }
    }

    private function unsent(InvoiceIssued $event): ?Invoice
    {
        return $event->actorId !== null
            ? null
            : Invoice::query()->with('deal')->whereNotNull('origin')->where('status', InvoiceStatus::Issued)->find($event->invoiceId);
    }
}
