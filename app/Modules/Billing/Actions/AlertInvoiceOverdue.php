<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Communications\Queries\ContactReachability;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Platform\Queries\PermissionHolders;
use Carbon\CarbonImmutable;

/**
 * Tells accounts that an invoice is still unpaid after its due date (DES-0008
 * "Notification types", `billing.invoice_overdue`), and whether the customer
 * can be reminded by email at all. Accounts are the users who may edit every
 * invoice draft, as for `AlertInvoiceToReview`.
 */
class AlertInvoiceOverdue
{
    /**
     * The notification type Billing registers.
     */
    public const string TYPE = 'billing.invoice_overdue';

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly PermissionHolders $permissionHolders,
        private readonly ContactReachability $reachability,
        private readonly MoneyFormatter $moneyFormatter,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  string  $idempotencyKey  One alert per key
     */
    public function handle(Invoice $invoice, string $idempotencyKey): void
    {
        $dateFormat = $this->settings->get(RegionalSettings::class)->date_format->phpFormat();
        $body = [__(':deal: :amount was due on :date.', [
            'deal' => $invoice->deal->title,
            'amount' => $this->moneyFormatter->format($invoice->balance_due),
            'date' => CarbonImmutable::parse($invoice->due_date)->format($dateFormat),
        ])];

        if (! $this->reachability->isReachable($invoice->contact)) {
            $body[] = $this->reachability->hasBounced($invoice->contact)
                ? __('Emails to the customer came back, so the CRM cannot send a reminder.')
                : __('The customer has no email address, so the CRM cannot send a reminder.');
        }

        $this->notifyUsers->handle(
            self::TYPE,
            $this->permissionHolders->activeUsersWith(Invoice::UPDATE_PERMISSION, VisibilityScope::All),
            new NotificationData(
                title: __('Invoice :number is overdue', ['number' => $invoice->number]),
                body: implode(' ', $body),
                url: route('invoices.show', $invoice, absolute: false),
                subject: $invoice,
            ),
            $idempotencyKey,
        );
    }
}
