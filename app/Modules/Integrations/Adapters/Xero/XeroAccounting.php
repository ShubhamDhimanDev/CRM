<?php

namespace App\Modules\Integrations\Adapters\Xero;

use App\Modules\Accounting\Contracts\AccountingRefused;
use App\Modules\Accounting\Contracts\AccountingSystem;
use App\Modules\Accounting\Contracts\AccountingUnavailable;
use App\Modules\Accounting\Data\AccountingChoices;
use App\Modules\Accounting\Data\AccountingOrganisation;
use App\Modules\Accounting\Data\CreatedDocument;
use App\Modules\Accounting\Data\CreditNoteEntry;
use App\Modules\Accounting\Data\Customer;
use App\Modules\Accounting\Data\EntryLine;
use App\Modules\Accounting\Data\FoundCustomer;
use App\Modules\Accounting\Data\InvoiceEntry;
use App\Modules\Accounting\Data\MoneyEntry;
use App\Modules\Accounting\Enums\LinkType;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Platform\Data\Money;
use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Locale;

/**
 * Sends invoices to Xero (DES-0035), with the Accounting API 2.0.
 *
 * Everything is created with PUT: a POST of an invoice whose number exists
 * would change that invoice, also when a bookkeeper wrote it.
 */
class XeroAccounting implements AccountingSystem
{
    /**
     * What counts as gone.
     */
    private const array GONE = ['VOIDED', 'DELETED'];

    private const int DESCRIPTION_MAX = 4000;

    private const int NAME_MAX = 255;

    private const int LIST_MAX = 100;

    public function __construct(
        private readonly XeroApi $xero,
        private readonly ActiveConnection $connections,
    ) {}

    public function key(): string
    {
        return XeroApi::KEY;
    }

    public function label(): string
    {
        return XeroApi::LABEL;
    }

    public function isAvailable(): bool
    {
        return $this->connections->exists(XeroApi::KEY);
    }

    public function organisation(): ?AccountingOrganisation
    {
        $connection = $this->connections->for(XeroApi::KEY);

        return $connection?->external_account_id === null ? null : new AccountingOrganisation($connection->external_account_id, $connection->label);
    }

    public function invoiceUrl(string $invoiceId): string
    {
        return 'https://go.xero.com/AccountsReceivable/View.aspx?'.Arr::query(['InvoiceID' => $invoiceId]);
    }

    public function choices(): AccountingChoices
    {
        $accounts = array_filter($this->records($this->get('Accounts', userIsWaiting: true), 'Accounts'), fn (array $account): bool => ($account['Status'] ?? null) === 'ACTIVE');
        $rates = array_filter($this->records($this->get('TaxRates', userIsWaiting: true), 'TaxRates'), fn (array $rate): bool => ($rate['Status'] ?? null) === 'ACTIVE' && ($rate['CanApplyToRevenue'] ?? false) === true);
        $sales = array_filter($accounts, fn (array $account): bool => ($account['Class'] ?? null) === 'REVENUE' && $this->text($account, 'Code') !== null);
        $payment = array_filter($accounts, fn (array $account): bool => ($account['Type'] ?? null) === 'BANK' || ($account['EnablePaymentsToAccount'] ?? false) === true);

        return new AccountingChoices(
            salesAccounts: array_values(array_map(fn (array $account): array => ['value' => (string) $this->text($account, 'Code'), 'label' => $this->accountLabel($account)], $sales)),
            // A bank account may have no code.
            paymentAccounts: array_values(array_map(fn (array $account): array => ['value' => (string) $this->text($account, 'AccountID'), 'label' => $this->accountLabel($account)], $payment)),
            taxRates: array_values(array_map(fn (array $rate): array => [
                'value' => (string) $this->text($rate, 'TaxType'),
                'label' => $this->text($rate, 'Name') ?? (string) $this->text($rate, 'TaxType'),
                'percent' => $this->amount($rate, 'EffectiveRate')->storageValue(),
            ], $rates)),
        );
    }

    public function currentCustomer(string $customerId): ?string
    {
        $contact = $this->find("Contacts/{$customerId}", 'Contacts');

        return $contact === null ? null : $this->id($contact, $this->text($contact, 'MergedToContactID') === null ? 'ContactID' : 'MergedToContactID');
    }

    /**
     * By the CRM's own reference, or by name. The same name alone is enough
     * for a company; two people can share one, so their email address has to
     * match too.
     */
    public function findCustomer(Customer $customer): ?FoundCustomer
    {
        foreach ($this->contacts($customer->reference()) as $contact) {
            if ($this->text($contact, 'ContactNumber') === $customer->reference()) {
                return new FoundCustomer($this->id($contact, 'ContactID'), isOwn: true);
            }
        }

        foreach ($this->contactsNamed($customer->name) as $contact) {
            $isSame = $customer->type === LinkType::Company
                || ($customer->email !== null && mb_strtolower((string) $this->text($contact, 'EmailAddress')) === mb_strtolower($customer->email));

            // Another customer of the CRM is never the same one.
            if ($isSame && $this->text($contact, 'ContactNumber') === null) {
                return new FoundCustomer($this->id($contact, 'ContactID'), isOwn: false);
            }
        }

        return null;
    }

    public function createCustomer(Customer $customer, string $key): string
    {
        // Names are unique in Xero.
        $isTaken = $this->contactsNamed($customer->name) !== [];

        return $this->id($this->put('Contacts', 'Contacts', [
            ...$this->contact($customer),
            'ContactNumber' => $customer->reference(),
            'Name' => $this->contactName($customer, $isTaken),
        ], $key), 'ContactID');
    }

    public function updateCustomer(string $customerId, Customer $customer): void
    {
        $isTaken = array_any($this->contactsNamed($customer->name), fn (array $contact): bool => $this->text($contact, 'ContactID') !== $customerId);

        $this->post("Contacts/{$customerId}", [
            ...$this->contact($customer),
            'ContactID' => $customerId,
            'Name' => $this->contactName($customer, $isTaken),
        ]);
    }

    /**
     * Known by its link back to the CRM, so an invoice somebody else gave the
     * same number is never taken for it.
     */
    public function findInvoice(InvoiceEntry $invoice): ?CreatedDocument
    {
        foreach ($this->records($this->get('Invoices', ['InvoiceNumbers' => $invoice->number]), 'Invoices') as $listed) {
            $found = ($listed['Type'] ?? null) === 'ACCREC' ? $this->find('Invoices/'.$this->id($listed, 'InvoiceID'), 'Invoices') : null;

            if ($found !== null && $this->text($found, 'Url') === $invoice->url && ! $this->isGone($found)) {
                return $this->document($found, 'InvoiceID');
            }
        }

        return null;
    }

    public function createInvoice(InvoiceEntry $invoice, string $customerId, string $key): CreatedDocument
    {
        return $this->document($this->put('Invoices', 'Invoices', [
            'Type' => 'ACCREC',
            'Status' => 'AUTHORISED',
            'Contact' => ['ContactID' => $customerId],
            'InvoiceNumber' => $invoice->number,
            'Reference' => $invoice->reference,
            'Url' => $invoice->url,
            'Date' => $invoice->issueDate,
            'DueDate' => $invoice->dueDate,
            'CurrencyCode' => $invoice->currency,
            ...$this->lines($invoice->lines),
        ], $key, ['unitdp' => 4]), 'InvoiceID');
    }

    public function voidInvoice(string $invoiceId): void
    {
        $this->end("Invoices/{$invoiceId}", 'Invoices', ['InvoiceID' => $invoiceId, 'Status' => 'VOIDED']);
    }

    public function findCreditNote(CreditNoteEntry $creditNote): ?CreatedDocument
    {
        $number = str_replace(['\\', '"'], '', $creditNote->number);

        foreach ($this->records($this->get('CreditNotes', ['where' => "CreditNoteNumber==\"{$number}\""]), 'CreditNotes') as $found) {
            if ($this->text($found, 'Reference') === $creditNote->reference && ! $this->isGone($found)) {
                return $this->document($found, 'CreditNoteID');
            }
        }

        return null;
    }

    public function createCreditNote(CreditNoteEntry $creditNote, string $invoiceId, string $key): CreatedDocument
    {
        // Xero sets a credit note only against invoices of the same contact, which may have been merged since.
        $contact = $this->find("Invoices/{$invoiceId}", 'Invoices')['Contact'] ?? null;

        return $this->document($this->put('CreditNotes', 'CreditNotes', [
            'Type' => 'ACCRECCREDIT',
            'Status' => 'AUTHORISED',
            'Contact' => ['ContactID' => $this->id(is_array($contact) ? $contact : [], 'ContactID')],
            'CreditNoteNumber' => $creditNote->number,
            'Reference' => $creditNote->reference,
            'Date' => $creditNote->issueDate,
            'CurrencyCode' => $creditNote->currency,
            ...$this->lines($creditNote->lines),
        ], $key, ['unitdp' => 4]), 'CreditNoteID');
    }

    public function voidCreditNote(string $creditNoteId): void
    {
        $this->end("CreditNotes/{$creditNoteId}", 'CreditNotes', ['CreditNoteID' => $creditNoteId, 'Status' => 'VOIDED']);
    }

    public function findAllocation(string $creditNoteId, string $invoiceId): ?string
    {
        foreach ($this->nested($this->find("CreditNotes/{$creditNoteId}", 'CreditNotes'), 'Allocations') as $allocation) {
            if (Arr::get($allocation, 'Invoice.InvoiceID') === $invoiceId) {
                return $this->id($allocation, 'AllocationID');
            }
        }

        return null;
    }

    public function allocate(string $creditNoteId, string $invoiceId, MoneyEntry $entry, string $key): string
    {
        $allocation = $this->put("CreditNotes/{$creditNoteId}/Allocations", 'Allocations', [
            'Invoice' => ['InvoiceID' => $invoiceId],
            'Amount' => $this->number($entry->amount),
            'Date' => $entry->date,
        ], $key);

        return $this->text($allocation, 'AllocationID') === null
            ? $this->findAllocation($creditNoteId, $invoiceId) ?? throw $this->unclear()
            : $this->id($allocation, 'AllocationID');
    }

    public function removeAllocation(string $creditNoteId, string $allocationId): void
    {
        try {
            $this->send(fn (PendingRequest $http): Response => $http->delete($this->path("CreditNotes/{$creditNoteId}/Allocations/{$allocationId}")));
        } catch (AccountingRefused $exception) {
            $left = $this->nested($this->find("CreditNotes/{$creditNoteId}", 'CreditNotes'), 'Allocations');

            if (array_any($left, fn (array $allocation): bool => $this->text($allocation, 'AllocationID') === $allocationId)) {
                throw $exception;
            }
        }
    }

    public function findPayment(string $invoiceId, MoneyEntry $entry): ?string
    {
        return $this->paymentOn("Invoices/{$invoiceId}", 'Invoices', $entry);
    }

    public function createPayment(string $invoiceId, MoneyEntry $entry, string $key): string
    {
        return $this->pay(['Invoice' => ['InvoiceID' => $invoiceId]], $entry, $key);
    }

    public function findRefund(string $creditNoteId, MoneyEntry $entry): ?string
    {
        return $this->paymentOn("CreditNotes/{$creditNoteId}", 'CreditNotes', $entry);
    }

    public function createRefund(string $creditNoteId, MoneyEntry $entry, string $key): string
    {
        return $this->pay(['CreditNote' => ['CreditNoteID' => $creditNoteId]], $entry, $key);
    }

    public function removePayment(string $paymentId): void
    {
        $this->end("Payments/{$paymentId}", 'Payments', ['Status' => 'DELETED']);
    }

    /**
     * @param  array<string, array<string, string>>  $on
     */
    private function pay(array $on, MoneyEntry $entry, string $key): string
    {
        return $this->id($this->put('Payments', 'Payments', [
            ...$on,
            'Account' => ['AccountID' => $entry->account],
            'Date' => $entry->date,
            'Amount' => $this->number($entry->amount),
            'Reference' => $entry->reference,
        ], $key), 'PaymentID');
    }

    private function paymentOn(string $path, string $collection, MoneyEntry $entry): ?string
    {
        foreach ($this->nested($this->find($path, $collection), 'Payments') as $payment) {
            if ($this->text($payment, 'Reference') === $entry->reference && $this->amount($payment, 'Amount')->equals($entry->amount) && ! $this->isGone($payment)) {
                return $this->id($payment, 'PaymentID');
            }
        }

        return null;
    }

    /**
     * Net amounts with the tax the CRM worked out. Without a unit price Xero
     * works it out from the line, so discounts and rounding never make its
     * total differ.
     *
     * @param  list<EntryLine>  $lines
     * @return array{LineAmountTypes: string, LineItems: list<array<string, mixed>>}
     */
    private function lines(array $lines): array
    {
        return [
            'LineAmountTypes' => 'Exclusive',
            'LineItems' => array_map(fn (EntryLine $line): array => [
                'Description' => Str::limit($line->description, self::DESCRIPTION_MAX - 3),
                'Quantity' => (float) $line->quantity,
                'LineAmount' => $this->number($line->net),
                'TaxAmount' => $this->number($line->tax),
                'TaxType' => $line->taxRate,
                'AccountCode' => $line->account,
            ], $lines),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contact(Customer $customer): array
    {
        $country = $customer->countryCode === null ? null : Locale::getDisplayRegion('-'.$customer->countryCode, 'en');
        $address = array_filter([
            'AddressLine1' => $customer->addressLine1,
            'AddressLine2' => $customer->addressLine2,
            'City' => $customer->locality,
            'Region' => $customer->region,
            'PostalCode' => $customer->postcode,
        ], fn (?string $part): bool => $part !== null);

        return array_filter([
            'EmailAddress' => $customer->email,
            'TaxNumber' => $customer->businessNumber,
            // Xero prints this type on invoices.
            'Addresses' => $address === [] ? null : [['AddressType' => 'POBOX', ...$address, ...($country === null || $country === false ? [] : ['Country' => $country])]],
            'Phones' => $customer->phone === null ? null : [['PhoneType' => 'DEFAULT', 'PhoneNumber' => $customer->phone]],
        ], fn (mixed $value): bool => $value !== null);
    }

    private function contactName(Customer $customer, bool $isTaken): string
    {
        $suffix = $isTaken ? " (CRM {$customer->id})" : '';

        return mb_substr($customer->name, 0, self::NAME_MAX - mb_strlen($suffix)).$suffix;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function contactsNamed(string $name): array
    {
        return array_values(array_filter(
            $this->contacts($name),
            fn (array $contact): bool => mb_strtolower((string) $this->text($contact, 'Name')) === mb_strtolower($name),
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function contacts(string $words): array
    {
        return $this->records($this->get('Contacts', ['searchTerm' => $words, 'page' => 1, 'pageSize' => self::LIST_MAX]), 'Contacts');
    }

    /**
     * Voids or deletes. When Xero refuses because somebody did it there
     * already, that is fine.
     *
     * @param  array<string, string>  $change
     */
    private function end(string $path, string $collection, array $change): void
    {
        try {
            $this->post($path, $change);
        } catch (AccountingRefused $exception) {
            $record = $this->find($path, $collection);

            if ($record !== null && ! $this->isGone($record)) {
                throw $exception;
            }
        }
    }

    /**
     * One record, or null when Xero does not know it.
     *
     * @return array<string, mixed>|null
     */
    private function find(string $path, string $collection): ?array
    {
        $response = $this->send(fn (PendingRequest $http): Response => $http->get($this->path($path)), missingIsNull: true);

        return $response === null ? null : $this->records($response, $collection)[0] ?? null;
    }

    /**
     * @param  array<string, int|string>  $query
     */
    private function get(string $path, array $query = [], bool $userIsWaiting = false): Response
    {
        return $this->send(fn (PendingRequest $http): Response => $http->get($this->path($path), $query), $userIsWaiting) ?? throw $this->unclear();
    }

    /**
     * @param  array<string, mixed>  $change
     */
    private function post(string $path, array $change): void
    {
        $this->send(fn (PendingRequest $http): Response => $http->post($this->path($path), $change));
    }

    /**
     * Creates one record and gives it back as Xero stored it.
     *
     * @param  array<string, mixed>  $record
     * @param  array<string, int>  $query
     * @return array<string, mixed>
     */
    private function put(string $path, string $collection, array $record, string $key, array $query = []): array
    {
        $response = $this->send(fn (PendingRequest $http): Response => $http
            ->withHeader('Idempotency-Key', $key)
            ->withQueryParameters($query)
            ->put($this->path($path), [$collection => [$record]]));

        $created = $response === null ? null : $this->records($response, $collection)[0] ?? null;

        if ($created === null) {
            throw $this->unclear();
        }

        $problems = $this->messages($created);

        return $problems === [] ? $created : throw $this->refused($problems);
    }

    /**
     * @param  Closure(PendingRequest): Response  $send
     *
     * @throws AccountingRefused
     * @throws AccountingUnavailable
     */
    private function send(Closure $send, bool $userIsWaiting = false, bool $missingIsNull = false): ?Response
    {
        $connection = $this->connections->for(XeroApi::KEY) ?? throw new AccountingUnavailable(__('Xero is not connected.'));
        $problems = [];

        try {
            return $this->xero->call($connection, $send, $userIsWaiting, function (Response $response) use (&$problems): void {
                $answer = $response->json();
                $problems = is_array($answer) ? $this->messages($answer) : [];
            });
        } catch (IntegrationRequestFailed $exception) {
            if ($exception->status === 404 && $missingIsNull) {
                return null;
            }

            // The sign-in or the connection is the problem, not this record.
            if ($exception->isOutage() || in_array($exception->status, [401, 403, 409], true) || $exception->errorCode === XeroApi::INVALID_GRANT) {
                throw new AccountingUnavailable($exception->getMessage(), $exception->retryAfter);
            }

            throw $problems === [] ? new AccountingRefused($exception->getMessage()) : $this->refused($problems);
        }
    }

    /**
     * What Xero has against a record, in its own words: they name the account,
     * the lock date or the contact that is the matter.
     *
     * @param  array<array-key, mixed>  $answer
     * @return list<string>
     */
    private function messages(array $answer): array
    {
        $messages = [];

        foreach ([$answer, ...$this->nested($answer, 'Elements')] as $element) {
            foreach ($this->nested($element, 'ValidationErrors') as $error) {
                $messages[] = $this->text($error, 'Message');
            }
        }

        return array_values(array_unique(array_filter($messages, fn (?string $message): bool => $message !== null)));
    }

    /**
     * @param  non-empty-list<string>  $problems
     */
    private function refused(array $problems): AccountingRefused
    {
        return new AccountingRefused(__('Xero says: :problems', ['problems' => implode(' ', $problems)]));
    }

    /**
     * Whether it was created is not known, so it is looked for next time.
     */
    private function unclear(): AccountingUnavailable
    {
        return new AccountingUnavailable(__('Xero gave an answer the CRM does not understand.'));
    }

    private function path(string $path): string
    {
        return "api.xro/2.0/{$path}";
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function records(Response $response, string $collection): array
    {
        $answer = $response->json();

        return $this->nested(is_array($answer) ? $answer : [], $collection);
    }

    /**
     * @param  array<array-key, mixed>|null  $record
     * @return list<array<string, mixed>>
     */
    private function nested(?array $record, string $key): array
    {
        $list = $record[$key] ?? null;

        return is_array($list) ? array_values(array_filter($list, is_array(...))) : [];
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function document(array $record, string $idKey): CreatedDocument
    {
        return new CreatedDocument($this->id($record, $idKey), $this->amount($record, 'Total'));
    }

    /**
     * @param  array<array-key, mixed>  $record
     */
    private function id(array $record, string $key): string
    {
        $id = $this->text($record, $key);

        // It becomes part of addresses.
        return $id !== null && preg_match('/^[A-Za-z0-9-]{1,64}$/', $id) === 1 ? $id : throw $this->unclear();
    }

    /**
     * @param  array<array-key, mixed>  $record
     */
    private function text(array $record, string $key): ?string
    {
        $value = $record[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $record
     */
    private function isGone(array $record): bool
    {
        return in_array($record['Status'] ?? null, self::GONE, true);
    }

    /**
     * @param  array<array-key, mixed>  $record
     */
    private function amount(array $record, string $key): Money
    {
        $value = $record[$key] ?? null;
        $text = is_int($value) || is_float($value) ? sprintf('%.4F', $value) : $value;

        return is_string($text) && preg_match('/^-?\d+(\.\d{1,4})?$/D', $text) === 1 && is_numeric($text) ? Money::of($text) : throw $this->unclear();
    }

    /**
     * Xero reads amounts as JSON numbers. A float holds every amount an
     * invoice can have to the cent.
     */
    private function number(Money $amount): float
    {
        return (float) $amount->storageValue();
    }

    /**
     * @param  array<string, mixed>  $account
     */
    private function accountLabel(array $account): string
    {
        return implode(' - ', array_filter([$this->text($account, 'Code'), $this->text($account, 'Name')], fn (?string $part): bool => $part !== null));
    }
}
