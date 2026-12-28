<?php

namespace App\Modules\Payments\Jobs;

use App\Modules\Payments\Actions\FailRefund;
use App\Modules\Payments\Actions\SendRefundToGateway;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/**
 * Asks the gateway again for a refund it gave no answer about (DES-0023). It
 * does nothing when the refund is finished already, which is the normal case.
 *
 * Gateways remember a key for a day, so every try ends well within it. After
 * the last one a person has to look at the provider; when its webhook reports
 * the refund later, it counts after all.
 */
class FinishRefund implements ShouldQueue
{
    use Queueable;

    /**
     * Seconds before the first try, while the person who asked still waits.
     */
    public const int WAIT = 120;

    public int $tries = 8;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 300, 900, 3600, 7200, 14400, 14400];

    public function __construct(public int $refundId)
    {
        $this->onQueue(QueueName::Integrations->value);
    }

    /**
     * @throws RuntimeException when the gateway gives no answer; the job tries again
     */
    public function handle(SendRefundToGateway $sendRefundToGateway): void
    {
        $refund = PaymentRefund::query()->find($this->refundId);

        if ($refund !== null) {
            $sendRefundToGateway->again($refund);
        }
    }

    public function failed(): void
    {
        $refund = PaymentRefund::query()->find($this->refundId);

        if ($refund !== null && $refund->isPending()) {
            app(FailRefund::class)->handle($refund, __('The payment provider gave no answer. Look there first whether the refund was made, before you try again.'), tellAccounts: true);
        }
    }
}
