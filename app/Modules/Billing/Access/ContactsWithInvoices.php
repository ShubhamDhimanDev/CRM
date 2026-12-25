<?php

namespace App\Modules\Billing\Access;

use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Contacts\Contracts\ContactDeletionGuard;
use App\Modules\Contacts\Models\Contact;

/**
 * A contact with an invoice cannot be deleted, also when it is paid or void:
 * the invoice is a tax record. Discarded drafts do not count.
 */
class ContactsWithInvoices implements ContactDeletionGuard
{
    public function refusal(Contact $contact): ?string
    {
        $count = Invoice::query()->where('contact_id', $contact->id)->whereNotIn('status', [InvoiceStatus::Discarded])->count();

        return $count === 0 ? null : trans_choice('This contact still has :count invoice and cannot be deleted.|This contact still has :count invoices and cannot be deleted.', $count, ['count' => $count]);
    }
}
