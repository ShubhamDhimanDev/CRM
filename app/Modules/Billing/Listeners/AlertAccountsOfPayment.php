<?php

namespace App\Modules\Billing\Listeners;

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Events\InvoicePaid;
use App\Modules\Billing\Events\InvoicePaymentApplied;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Platform\Queries\PermissionHolders;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;

/**
 * Tells accounts when an invoice is paid (DES-0011 A2, `billing.invoice_paid`)
 * and when more money came than was due, also for a void invoice (V13,
 * `billing.overpayment`). Accounts are the users who may edit every invoice
 * draft, as for `AlertInvoiceToReview`. Who recorded the payment knows that
 * the invoice is paid, and is not told.
 */
class AlertAccountsOfPayment implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public const string PAID = 'billing.invoice_paid';

    public const string OVERPAID = 'billing.overpayment';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly PermissionHolders $permissionHolders,
        private readonly MoneyFormatter $moneyFormatter,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Notifications->value;
    }

    public function handle(InvoicePaid|InvoicePaymentApplied $event): void
    {
        $invoice = Invoice::query()->with('deal')->find($event->invoiceId);

        if ($invoice === null) {
            return;
        }

        $accounts = $this->permissionHolders->activeUsersWith(Invoice::UPDATE_PERMISSION, VisibilityScope::All);

        // The payment can be undone again by now.
        if ($event instanceof InvoicePaid && $invoice->status === InvoiceStatus::Paid) {
            $this->notify(
                self::PAID,
                $accounts->reject(fn (User $user): bool => $user->id === $event->actorId),
                $invoice,
                __('Invoice :number is paid', ['number' => $invoice->number]),
                __(':deal: :total received in full.', ['deal' => $invoice->deal->title, 'total' => $this->moneyFormatter->format($invoice->total)]),
                $event->paymentId,
            );
        }

        if ($invoice->balance_due->isNegative()) {
            $excess = ['amount' => $this->moneyFormatter->format(Money::zero()->minus($invoice->balance_due))];

            $this->notify(
                self::OVERPAID,
                $accounts,
                $invoice,
                __('Too much paid on invoice :number', ['number' => $invoice->number]),
                $invoice->status === InvoiceStatus::Void
                    ? __('The invoice is void, but :amount was paid. Refund it on the page of the invoice.', $excess)
                    : __(':amount more than is owed was paid. Refund it on the page of the invoice.', $excess),
                $event->paymentId,
            );
        }
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function notify(string $type, Collection $users, Invoice $invoice, string $title, string $body, int $paymentId): void
    {
        $this->notifyUsers->handle($type, $users, new NotificationData(
            title: $title,
            body: $body,
            url: route('invoices.show', $invoice, absolute: false),
            subject: $invoice,
        ), "payment:{$paymentId}");
    }
}
