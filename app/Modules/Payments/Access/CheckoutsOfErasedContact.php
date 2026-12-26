<?php

namespace App\Modules\Payments\Access;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Contacts\Contracts\ContactErasureParticipant;
use App\Modules\Contacts\Data\ErasedRecords;
use App\Modules\Contacts\Data\RecordLink;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Models\PaymentCheckout;

/**
 * Has erasing wait while the customer pays online (DES-0013 E2). Payments
 * themselves stay with their invoice.
 */
class CheckoutsOfErasedContact implements ContactErasureParticipant
{
    public function label(): string
    {
        return __('Online payments under way');
    }

    /**
     * None is erased.
     */
    public function count(Contact $contact): int
    {
        return 0;
    }

    public function refusals(Contact $contact): array
    {
        return array_values(Invoice::query()
            ->where('contact_id', $contact->id)
            ->whereIn('id', PaymentCheckout::query()
                ->select('invoice_id')
                ->where(fn ($underWay) => $underWay
                    ->where('status', CheckoutStatus::Processing)
                    ->orWhere(fn ($open) => $open
                        ->whereIn('status', [CheckoutStatus::Pending, CheckoutStatus::Open])
                        ->where('expires_at', '>', now()))))
            ->orderBy('id')
            ->get()
            ->map(fn (Invoice $invoice): RecordLink => new RecordLink(
                __('An online payment of an invoice is under way. Wait until it is finished.'),
                $invoice,
                $invoice->number,
                route('invoices.show', $invoice, absolute: false),
            ))
            ->all());
    }

    public function kept(Contact $contact): array
    {
        return [];
    }

    public function erase(Contact $contact): ErasedRecords
    {
        return new ErasedRecords;
    }
}
