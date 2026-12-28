<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Platform\Queries\PermissionHolders;

/**
 * Tells accounts that an invoice the CRM made by itself needs them (DES-0011
 * V4): it waits as a draft, or it could not be sent. Notification type
 * `billing.invoice_review`. Accounts are the users who may edit every invoice
 * draft. Each invoice alerts once for either.
 */
class AlertInvoiceToReview
{
    /**
     * The notification type Billing registers.
     */
    public const string TYPE = 'billing.invoice_review';

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly PermissionHolders $permissionHolders,
        private readonly MoneyFormatter $moneyFormatter,
    ) {}

    /**
     * @param  bool  $issuingFailed  The settings say to issue it, but that did not work
     */
    public function handle(Invoice $draft, bool $issuingFailed = false): void
    {
        $values = ['deal' => $draft->deal->title, 'total' => $this->moneyFormatter->format($draft->total)];
        // With the trigger `job_completed` the deal can still be open.
        $body = [$draft->deal->status === DealStatus::Won
            ? __(':deal was won. The draft is over :total.', $values)
            : __('A job for :deal is done. The draft is over :total.', $values)];

        if ($draft->needs_review) {
            $body[] = $draft->quote_id === null
                ? __('There is no accepted quote, so check its line and amount.')
                : __('The deal is worth something else than the accepted quote, so check the amount.');
        } elseif ($issuingFailed) {
            $body[] = __('It could not be issued automatically.');
        }

        $this->alert($draft, __('Invoice to review: :deal', ['deal' => $draft->deal->title]), implode(' ', $body), "invoice:{$draft->id}");
    }

    /**
     * An automatic invoice that is issued, but whose email did not go out.
     *
     * @param  string|null  $reason  A sentence, when it is known
     */
    public function notSent(Invoice $invoice, ?string $reason = null): void
    {
        $this->alert(
            $invoice,
            __('Invoice :number was not sent', ['number' => $invoice->number]),
            trim(__('The CRM issued it for :deal, but could not email it.', ['deal' => $invoice->deal->title]).' '.$reason),
            "invoice:{$invoice->id}:not_sent",
        );
    }

    private function alert(Invoice $invoice, string $title, string $body, string $key): void
    {
        $this->notifyUsers->handle(
            self::TYPE,
            $this->permissionHolders->activeUsersWith(Invoice::UPDATE_PERMISSION, VisibilityScope::All),
            new NotificationData(
                title: $title,
                body: $body,
                url: route('invoices.show', $invoice, absolute: false),
                subject: $invoice,
            ),
            $key,
        );
    }
}
