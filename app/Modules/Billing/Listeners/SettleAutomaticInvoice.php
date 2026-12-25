<?php

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Actions\AlertInvoiceToReview;
use App\Modules\Billing\Actions\IssueInvoice;
use App\Modules\Billing\Data\Settings\InvoicingSettings;
use App\Modules\Billing\Enums\InvoiceAutoMode;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Events\InvoiceCreated;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Validation\ValidationException;

/**
 * Decides what happens to an invoice the CRM made by itself (DES-0011 V2,
 * V4): it is issued when the settings say so and nobody has to review it;
 * else it stays a draft and accounts hears of it. An invoice written by hand
 * is left alone. `SendAutomaticInvoice` sends the issued one.
 */
class SettleAutomaticInvoice implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(
        private readonly IssueInvoice $issueInvoice,
        private readonly AlertInvoiceToReview $alertInvoiceToReview,
        private readonly Settings $settings,
    ) {}

    public function handle(InvoiceCreated $event): void
    {
        $draft = $this->draft($event);

        if ($draft === null) {
            return;
        }

        $issues = $this->settings->get(InvoicingSettings::class)->auto_mode !== InvoiceAutoMode::Draft && ! $draft->needs_review;

        if ($issues) {
            try {
                $this->issueInvoice->handle(null, $draft);

                return;
            } catch (ValidationException) {
                // It is not complete, for example over nothing, or someone was faster.
                $draft = $this->draft($event);
            }
        }

        if ($draft !== null) {
            $this->alertInvoiceToReview->handle($draft, issuingFailed: $issues);
        }
    }

    /**
     * After the last try: the draft must not wait unnoticed.
     */
    public function failed(InvoiceCreated $event): void
    {
        $draft = $this->draft($event);

        if ($draft !== null) {
            $this->alertInvoiceToReview->handle($draft, issuingFailed: true);
        }
    }

    /**
     * The automatic invoice while it is a draft.
     */
    private function draft(InvoiceCreated $event): ?Invoice
    {
        return Invoice::query()->with('deal')->whereNotNull('origin')->where('status', InvoiceStatus::Draft)->find($event->invoiceId);
    }
}
