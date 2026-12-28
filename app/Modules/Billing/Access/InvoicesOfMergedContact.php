<?php

namespace App\Modules\Billing\Access;

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Contacts\Contracts\ContactMergeParticipant;
use App\Modules\Contacts\Models\Contact;

/**
 * Gives the invoices and credit notes of a merged contact to the survivor (DES-0011
 * "Listeners"). An issued invoice keeps the customer details it was issued
 * with. The count leaves out discarded drafts, which nobody sees.
 */
class InvoicesOfMergedContact implements ContactMergeParticipant
{
    public function label(): string
    {
        return __('Invoices');
    }

    public function count(Contact $contact): int
    {
        return Invoice::query()->where('contact_id', $contact->id)->where('status', '!=', InvoiceStatus::Discarded)->count();
    }

    public function move(Contact $merged, Contact $survivor, ?User $actor): void
    {
        Invoice::query()->where('contact_id', $merged->id)->toBase()->update(['contact_id' => $survivor->id]);
        CreditNote::query()->where('contact_id', $merged->id)->toBase()->update(['contact_id' => $survivor->id]);
    }
}
