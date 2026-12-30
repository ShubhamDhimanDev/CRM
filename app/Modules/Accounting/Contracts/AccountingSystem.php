<?php

namespace App\Modules\Accounting\Contracts;

use App\Modules\Accounting\Data\AccountingChoices;
use App\Modules\Accounting\Data\AccountingOrganisation;
use App\Modules\Accounting\Data\CreatedDocument;
use App\Modules\Accounting\Data\CreditNoteEntry;
use App\Modules\Accounting\Data\Customer;
use App\Modules\Accounting\Data\FoundCustomer;
use App\Modules\Accounting\Data\InvoiceEntry;
use App\Modules\Accounting\Data\MoneyEntry;

/**
 * An accounting system the CRM sends invoices to (REQ-0001 #51, DES-0035).
 * Integrations implements it for Xero; another system, such as MYOB, is one
 * more adapter.
 *
 * Every method may throw `AccountingUnavailable`, and all but the first four
 * `AccountingRefused`. A `create` method gets a key: with the same key the
 * system must not create a second one. A `find` method looks for what an
 * earlier `create` made whose answer never arrived; it must not return
 * something the CRM did not make. A `remove` or `void` method succeeds when
 * it is gone already.
 */
interface AccountingSystem
{
    public function key(): string;

    public function label(): string;

    public function isAvailable(): bool;

    /**
     * The connected set of books; null when nothing is connected.
     */
    public function organisation(): ?AccountingOrganisation;

    /**
     * The accounts and tax rates to choose from in the settings.
     */
    public function choices(): AccountingChoices;

    /**
     * A page a person can open.
     */
    public function invoiceUrl(string $invoiceId): string;

    /**
     * The customer's id today, which changes when two are merged there; null
     * when it is gone.
     */
    public function currentCustomer(string $customerId): ?string;

    /**
     * The one the CRM made before, or one that is surely the same customer.
     */
    public function findCustomer(Customer $customer): ?FoundCustomer;

    public function createCustomer(Customer $customer, string $key): string;

    public function updateCustomer(string $customerId, Customer $customer): void;

    public function findInvoice(InvoiceEntry $invoice): ?CreatedDocument;

    public function createInvoice(InvoiceEntry $invoice, string $customerId, string $key): CreatedDocument;

    public function voidInvoice(string $invoiceId): void;

    public function findCreditNote(CreditNoteEntry $creditNote): ?CreatedDocument;

    /**
     * For the customer of the invoice.
     */
    public function createCreditNote(CreditNoteEntry $creditNote, string $invoiceId, string $key): CreatedDocument;

    public function voidCreditNote(string $creditNoteId): void;

    public function findAllocation(string $creditNoteId, string $invoiceId): ?string;

    public function allocate(string $creditNoteId, string $invoiceId, MoneyEntry $entry, string $key): string;

    public function removeAllocation(string $creditNoteId, string $allocationId): void;

    public function findPayment(string $invoiceId, MoneyEntry $entry): ?string;

    public function createPayment(string $invoiceId, MoneyEntry $entry, string $key): string;

    public function findRefund(string $creditNoteId, MoneyEntry $entry): ?string;

    public function createRefund(string $creditNoteId, MoneyEntry $entry, string $key): string;

    /**
     * Takes back a payment or a refund.
     */
    public function removePayment(string $paymentId): void;
}
