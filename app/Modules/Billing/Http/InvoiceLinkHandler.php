<?php

namespace App\Modules\Billing\Http;

use App\Modules\Billing\Actions\RecordInvoiceView;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\CustomerInvoice;
use App\Modules\Platform\Contracts\PublicLinkHandler;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Models\PublicLink;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What the customer sees behind the link of an invoice (DES-0009 "Public
 * links"): the invoice with its PDF, what is paid and the ways to pay.
 */
class InvoiceLinkHandler implements PublicLinkHandler
{
    public function __construct(
        private readonly CustomerInvoice $customerInvoice,
        private readonly RecordInvoiceView $recordInvoiceView,
        private readonly Settings $settings,
    ) {}

    public static function purpose(): string
    {
        return Invoice::LINK_PURPOSE;
    }

    public function allows(PublicLink $link, Model $subject): bool
    {
        return $subject instanceof Invoice && ! in_array($subject->status, [InvoiceStatus::Draft, InvoiceStatus::Discarded, InvoiceStatus::Void], true);
    }

    public function closedReason(PublicLink $link, Model $subject): ?string
    {
        if (! $subject instanceof Invoice || $subject->status !== InvoiceStatus::Void) {
            return null;
        }

        return __('Invoice :number was cancelled. You do not have to pay it.', ['number' => $subject->number]);
    }

    public function viewed(PublicLink $link, Model $subject): void
    {
        if ($subject instanceof Invoice) {
            $this->recordInvoiceView->handle($subject);
        }
    }

    public function show(Request $request, PublicLink $link, Model $subject): Response
    {
        abort_unless($subject instanceof Invoice, 404);

        // First, because a gateway can take the money only when the customer comes back.
        $payments = $this->customerInvoice->payments($subject, $request->integer('checkout') ?: null);

        return Inertia::render('billing/public/show', [
            'token' => $link->token,
            'invoice' => $this->customerInvoice->handle($subject->refresh(), $link->token),
            'payments' => $payments,
            'contact' => $this->settings->get(BusinessSettings::class)->contact(),
            'isStaff' => $request->user() !== null,
        ]);
    }
}
