<?php

namespace App\Modules\Payments\Jobs;

use App\Modules\Payments\Actions\CancelReaderPayment;
use App\Modules\Payments\Actions\CheckReaderPayment;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/**
 * Ends a payment on a card reader that nobody finished (DES-0040). It does
 * nothing when it is over already, which is the normal case.
 */
class SettleReaderPayment implements ShouldQueue
{
    use Queueable;

    public int $tries = 8;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 60, 300, 900, 3600, 7200, 14400];

    public function __construct(public int $checkoutId)
    {
        $this->onQueue(QueueName::Integrations->value);
    }

    /**
     * @throws RuntimeException when the provider gives no clear answer; the job tries again
     */
    public function handle(CheckReaderPayment $checkReaderPayment, CancelReaderPayment $cancelReaderPayment): void
    {
        $checkout = PaymentCheckout::query()->find($this->checkoutId);

        if ($checkout !== null) {
            $cancelReaderPayment->handle($checkReaderPayment->handle($checkout));
        }
    }
}
