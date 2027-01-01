<?php

namespace App\Modules\Payments\Listeners;

use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Events\InvoiceCredited;
use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Events\InvoiceVoided;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Actions\CancelReaderPayment;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Payments\Queries\PaymentGateways;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;
use RuntimeException;

/**
 * Stops the open payment pages and card readers of an invoice that is void, paid (DES-0011
 * V13) or credited (DES-0023), so nobody pays it for nothing. Money that still arrives is recorded
 * and accounts is told to give it back.
 */
class EndCheckoutsOfSettledInvoice implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 5;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(
        private readonly PaymentGateways $gateways,
        private readonly CancelReaderPayment $cancelReaderPayment,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Integrations->value;
    }

    /**
     * @throws RuntimeException when a page could not be stopped; the job tries again
     */
    public function handle(InvoiceVoided|InvoicePaid|InvoiceCredited $event): void
    {
        // After a credit note an open page asks for too much, also when something is still due.
        $isSettled = $event instanceof InvoiceCredited || Invoice::query()->whereIn('status', [InvoiceStatus::Void, InvoiceStatus::Paid])->whereKey($event->invoiceId)->exists();

        if (! $isSettled) {
            return;
        }

        $failure = null;
        $checkouts = PaymentCheckout::query()
            ->where('invoice_id', $event->invoiceId)
            ->where('status', CheckoutStatus::Open)
            ->whereNotNull('external_id')
            ->get();

        foreach ($checkouts as $checkout) {
            try {
                $this->end($checkout);
            } catch (RuntimeException $exception) {
                $failure = $exception;
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
    }

    private function end(PaymentCheckout $checkout): void
    {
        if ($checkout->reader_id !== null) {
            $this->cancelReaderPayment->handle($checkout);

            return;
        }

        $gateway = $this->gateways->find($checkout->gateway);

        if ($gateway === null || ! $gateway->expireCheckout((string) $checkout->external_id)) {
            return;
        }

        // Its webhook can have come first.
        PaymentCheckout::query()
            ->whereKey($checkout->id)
            ->where('status', CheckoutStatus::Open)
            ->update(['status' => CheckoutStatus::Expired]);
    }
}
