<?php

namespace App\Modules\Billing\Jobs;

use App\Modules\Billing\Data\ReceivedPayment;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Platform\Actions\IssuePublicLink;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Enums\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Emails the customer a receipt for one payment (DES-0011 A2, #48), after the
 * payment is saved, so that a problem with the email never undoes it. Each
 * payment gets one receipt, however often this runs (V10).
 */
class SendPaymentReceipt implements ShouldQueue
{
    use Queueable;

    public const string TEMPLATE = 'payment_receipt';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    /**
     * @var numeric-string
     */
    public string $amount;

    public string $paidAt;

    public string $method;

    public ?string $reference;

    public function __construct(
        public int $invoiceId,
        public int $paymentId,
        ReceivedPayment $payment,
    ) {
        // Plain values, because an amount cannot be put on the queue.
        $this->amount = $payment->amount->storageValue();
        $this->paidAt = CarbonImmutable::instance($payment->paidAt)->toIso8601String();
        $this->method = $payment->method;
        $this->reference = $payment->reference;

        $this->onQueue(QueueName::Notifications->value);
    }

    public function handle(SendCustomerMessage $sendCustomerMessage, IssuePublicLink $issuePublicLink): void
    {
        $invoice = Invoice::query()->with(['contact', 'deal'])->find($this->invoiceId);

        if ($invoice === null || $invoice->status === InvoiceStatus::Void) {
            return;
        }

        $payment = new ReceivedPayment(Money::of($this->amount), CarbonImmutable::parse($this->paidAt), $this->method, $this->reference);

        DB::transaction(function () use ($invoice, $payment, $sendCustomerMessage, $issuePublicLink): void {
            $issuePublicLink->handle($invoice, Invoice::LINK_PURPOSE);

            $sendCustomerMessage->handle(new OutgoingMessage(
                template: self::TEMPLATE,
                subject: $invoice,
                contact: $invoice->contact,
                context: $invoice->deal,
                records: ['payment' => $payment],
                idempotencyKey: "billing.receipt:payment:{$this->paymentId}",
            ));
        });
    }
}
