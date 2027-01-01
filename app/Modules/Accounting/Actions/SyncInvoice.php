<?php

namespace App\Modules\Accounting\Actions;

use App\Modules\Accounting\Contracts\AccountingRefused;
use App\Modules\Accounting\Contracts\AccountingSystem;
use App\Modules\Accounting\Contracts\AccountingUnavailable;
use App\Modules\Accounting\Data\AccountingOrganisation;
use App\Modules\Accounting\Data\CreatedDocument;
use App\Modules\Accounting\Data\CreditNoteEntry;
use App\Modules\Accounting\Data\Customer;
use App\Modules\Accounting\Data\EntryLine;
use App\Modules\Accounting\Data\InvoiceEntry;
use App\Modules\Accounting\Data\InvoicePlan;
use App\Modules\Accounting\Data\MoneyEntry;
use App\Modules\Accounting\Data\PlannedEntry;
use App\Modules\Accounting\Data\Settings\AccountingSyncSettings;
use App\Modules\Accounting\Enums\LinkType;
use App\Modules\Accounting\Enums\SyncStatus;
use App\Modules\Accounting\Models\AccountingInvoice;
use App\Modules\Accounting\Models\AccountingLink;
use App\Modules\Billing\Enums\CreditNoteStatus;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\CreditNoteLine;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Brings the books in line with one invoice (DES-0035 A4): works out what
 * should be there, compares it with the links of what is, takes back what is
 * no longer right and creates what is missing. When nothing changed it calls
 * nobody, so it can run as often as one likes.
 *
 * Only `SyncInvoices` calls it, which runs one at a time.
 */
class SyncInvoice
{
    /**
     * The order in which things are taken back: whatever hangs on another
     * one goes first.
     */
    private const array REMOVAL = [LinkType::Refund, LinkType::Allocation, LinkType::Payment, LinkType::CreditNote, LinkType::Invoice];

    private AccountingSystem $system;

    private AccountingOrganisation $organisation;

    private AccountingSyncSettings $choices;

    public function __construct(
        private readonly Settings $settings,
        private readonly MoneyFormatter $money,
    ) {}

    /**
     * @throws AccountingUnavailable after noting it; the next invoice would fail too
     */
    public function handle(AccountingSystem $system, AccountingOrganisation $organisation, Invoice $invoice): AccountingInvoice
    {
        $this->system = $system;
        $this->organisation = $organisation;
        $this->choices = $this->settings->get(AccountingSyncSettings::class);

        // Before anything is read, and in whole seconds as the invoice has them: a change from now on is seen next time.
        $startedAt = CarbonImmutable::now()->startOfSecond();

        try {
            [$status, $message] = $this->sync($invoice);

            return $this->record($invoice, $status, $message, $startedAt);
        } catch (AccountingRefused $exception) {
            return $this->record($invoice, SyncStatus::Failed, $exception->getMessage(), $startedAt);
        } catch (AccountingUnavailable $exception) {
            $this->record($invoice, SyncStatus::Waiting, $exception->getMessage(), $startedAt);

            throw $exception;
        }
    }

    /**
     * @return array{SyncStatus, string|null} With what a person has to know or do
     *
     * @throws AccountingRefused
     * @throws AccountingUnavailable
     */
    private function sync(Invoice $invoice): array
    {
        $invoice = Invoice::query()->with(['lines', 'quote:id,number', 'company', 'creditNotes.lines'])->findOrFail($invoice->id);
        $isVoid = $invoice->status === InvoiceStatus::Void;
        $creditNotes = $invoice->creditNotes->filter(fn (CreditNote $note): bool => $note->status === CreditNoteStatus::Issued)->keyBy('id');
        $payments = Payment::query()->where('invoice_id', $invoice->id)->where('status', PaymentStatus::Succeeded)->orderBy('id')->get()->keyBy('id');
        $refunds = PaymentRefund::query()->whereIn('payment_id', $payments->modelKeys())->whereNull('failed_at')->orderBy('id')->get()->keyBy('id');
        [$pending, $made] = $refunds->partition(fn (PaymentRefund $refund): bool => $refund->isPending());

        $plan = InvoicePlan::of(
            $isVoid ? Money::zero() : $invoice->total,
            $payments->map(fn (Payment $payment): Money => $payment->amount)->all(),
            $creditNotes->map(fn (CreditNote $note): Money => $note->total)->all(),
            $made->map(fn (PaymentRefund $refund): Money => $refund->amount)->all(),
        );

        $this->takeBack($invoice, $isVoid, $creditNotes, $plan);

        if (! $isVoid) {
            $invoiceId = $this->placeInvoice($invoice);
            $creditNoteIds = $creditNotes->map(fn (CreditNote $note): string => $this->placeCreditNote($invoice, $note, $invoiceId))->all();

            foreach ($plan->entries as $entry) {
                $this->placeEntry($invoice, $invoiceId, $creditNoteIds[$entry->creditNoteId] ?? '', $entry, $payments, $creditNotes, $made);
            }
        }

        if ($pending->isNotEmpty()) {
            return [SyncStatus::Waiting, __('A refund is still on its way. It is sent once the payment provider has made it.')];
        }

        $note = $this->note($plan);

        return [$note === null ? SyncStatus::Synced : SyncStatus::Attention, $note];
    }

    /**
     * @param  Collection<int, CreditNote>  $creditNotes
     */
    private function takeBack(Invoice $invoice, bool $isVoid, Collection $creditNotes, InvoicePlan $plan): void
    {
        $links = $this->links()->where('invoice_id', $invoice->id)->get();
        $invoiceId = $links->firstWhere('type', LinkType::Invoice)->external_id ?? null;

        foreach (self::REMOVAL as $type) {
            foreach ($links->where('type', $type) as $link) {
                $stays = match ($type) {
                    LinkType::Invoice => ! $isVoid,
                    LinkType::CreditNote => ! $isVoid && $creditNotes->has($link->record_id),
                    default => array_any($plan->entries, fn (PlannedEntry $entry): bool => $entry->type === $type
                        && $entry->recordId === $link->record_id
                        && $entry->creditNoteId === $link->credit_note_id
                        && $link->amount?->equals($entry->amount) === true),
                };

                if (! $stays) {
                    $creditNoteId = $links->first(fn (AccountingLink $other): bool => $other->type === LinkType::CreditNote && $other->record_id === $link->credit_note_id)?->external_id;
                    $this->remove($link, $invoice, $invoiceId, $creditNoteId);
                    $link->delete();
                }
            }
        }
    }

    private function remove(AccountingLink $link, Invoice $invoice, ?string $invoiceId, ?string $creditNoteId): void
    {
        $entry = new MoneyEntry($link->amount ?? Money::zero(), '', $this->reference($link->type, $link->record_id, $link->credit_note_id));
        // Without an id nobody knows whether it was created, so it is looked for first.
        $id = $link->external_id ?? match ($link->type) {
            LinkType::Payment => $invoiceId === null ? null : $this->system->findPayment($invoiceId, $entry),
            LinkType::Refund => $creditNoteId === null ? null : $this->system->findRefund($creditNoteId, $entry),
            LinkType::Allocation => $invoiceId === null || $creditNoteId === null ? null : $this->system->findAllocation($creditNoteId, $invoiceId),
            LinkType::CreditNote => $this->findCreditNote($invoice, $link),
            LinkType::Invoice => $this->system->findInvoice($this->invoiceEntry($invoice, withLines: false))?->id,
            default => null,
        };

        if ($id === null) {
            return;
        }

        match ($link->type) {
            LinkType::Payment, LinkType::Refund => $this->system->removePayment($id),
            LinkType::Allocation => $this->system->removeAllocation((string) $creditNoteId, $id),
            LinkType::CreditNote => $this->system->voidCreditNote($id),
            LinkType::Invoice => $this->system->voidInvoice($id),
            default => null,
        };
    }

    private function findCreditNote(Invoice $invoice, AccountingLink $link): ?string
    {
        $note = $invoice->creditNotes->find($link->record_id);

        return $note === null ? null : $this->system->findCreditNote($this->creditNoteEntry($invoice, $note, withLines: false))?->id;
    }

    private function placeInvoice(Invoice $invoice): string
    {
        $link = $this->link(LinkType::Invoice, $invoice->id, invoice: $invoice);

        if ($link->external_id === null) {
            $entry = $this->invoiceEntry($invoice);
            // First, so that a problem with the customer leaves no trace of the invoice.
            $customerId = $this->placeCustomer($invoice);
            $this->placeDocument($link, fn (): ?CreatedDocument => $this->system->findInvoice($entry), fn (string $key): CreatedDocument => $this->system->createInvoice($entry, $customerId, $key));
        }

        return $this->ensureSameTotal($link, $invoice->total, (string) $invoice->number);
    }

    private function placeCreditNote(Invoice $invoice, CreditNote $note, string $invoiceId): string
    {
        $link = $this->link(LinkType::CreditNote, $note->id, invoice: $invoice);

        if ($link->external_id === null) {
            $entry = $this->creditNoteEntry($invoice, $note);
            $this->placeDocument($link, fn (): ?CreatedDocument => $this->system->findCreditNote($entry), fn (string $key): CreatedDocument => $this->system->createCreditNote($entry, $invoiceId, $key));
        }

        return $this->ensureSameTotal($link, $note->total, $note->number);
    }

    /**
     * @param  Collection<int, Payment>  $payments
     * @param  Collection<int, CreditNote>  $creditNotes
     * @param  Collection<int, PaymentRefund>  $refunds
     */
    private function placeEntry(Invoice $invoice, string $invoiceId, string $creditNoteId, PlannedEntry $planned, Collection $payments, Collection $creditNotes, Collection $refunds): void
    {
        $link = $this->link($planned->type, $planned->recordId, $planned->creditNoteId, $invoice);

        if ($link->external_id !== null) {
            return;
        }

        $link->amount = $planned->amount;
        $reference = $this->reference($planned->type, $planned->recordId, $planned->creditNoteId);

        if ($planned->type === LinkType::Allocation) {
            $entry = new MoneyEntry($planned->amount, $creditNotes->findOrFail($planned->recordId)->issue_date);
            $this->place($link, fn (): ?string => $this->system->findAllocation($creditNoteId, $invoiceId), fn (string $key): string => $this->system->allocate($creditNoteId, $invoiceId, $entry, $key));

            return;
        }

        if ($planned->type === LinkType::Payment) {
            $payment = $payments->findOrFail($planned->recordId);
            $entry = new MoneyEntry($planned->amount, $this->day($payment->paid_at), $reference, $this->account($payment->method));
            $this->place($link, fn (): ?string => $this->system->findPayment($invoiceId, $entry), fn (string $key): string => $this->system->createPayment($invoiceId, $entry, $key));

            return;
        }

        $refund = $refunds->findOrFail($planned->recordId);
        $entry = new MoneyEntry($planned->amount, $this->day($refund->detected_at), $reference, $this->account($refund->method ?? $refund->payment->method));
        $this->place($link, fn (): ?string => $this->system->findRefund($creditNoteId, $entry), fn (string $key): string => $this->system->createRefund($creditNoteId, $entry, $key));
    }

    /**
     * The customer is only sent with an invoice, never on its own.
     */
    private function placeCustomer(Invoice $invoice): string
    {
        $customer = $this->customer($invoice);
        $link = $this->link($customer->type, $customer->id);

        if ($link->external_id !== null) {
            $link->external_id = $this->system->currentCustomer($link->external_id);
            // The one that is gone must not be taken for the new one.
            $link->refusals += $link->external_id === null ? 1 : 0;
        }

        $found = $link->external_id === null ? $this->system->findCustomer($customer) : null;

        if ($found !== null) {
            $link->fill(['external_id' => $found->id, 'is_own' => $found->isOwn]);
        }

        if ($link->external_id === null) {
            $link->is_own = true;
            $id = $this->place($link, fn (): null => null, fn (string $key): string => $this->system->createCustomer($customer, $key));
        } else {
            $id = $link->external_id;

            if ($link->is_own && $link->fingerprint !== $customer->fingerprint()) {
                $this->system->updateCustomer($id, $customer);
            }
        }

        $link->fingerprint = $customer->fingerprint();
        $link->save();

        return $id;
    }

    /**
     * @param  Closure(): ?CreatedDocument  $find
     * @param  Closure(string): CreatedDocument  $create
     */
    private function placeDocument(AccountingLink $link, Closure $find, Closure $create): void
    {
        $keep = function (?CreatedDocument $document) use ($link): ?string {
            $link->amount = $document?->total;

            return $document?->id;
        };

        $this->place($link, fn (): ?string => $keep($find()), fn (string $key): string => (string) $keep($create($key)));
    }

    /**
     * Creates it once. The link is stored first; when it was there already an
     * earlier try got no answer, and what it may have created is looked for.
     *
     * @param  Closure(): ?string  $find
     * @param  Closure(string): string  $create
     */
    private function place(AccountingLink $link, Closure $find, Closure $create): string
    {
        $wasTried = $link->exists;
        $link->save();

        try {
            $id = ($wasTried ? $find() : null) ?? $create($link->idempotencyKey());
        } catch (AccountingRefused $exception) {
            $link->increment('refusals');

            throw $exception;
        }

        $link->external_id = $id;
        $link->save();

        return $id;
    }

    private function invoiceEntry(Invoice $invoice, bool $withLines = true): InvoiceEntry
    {
        return new InvoiceEntry(
            number: (string) $invoice->number,
            reference: (string) $invoice->quote?->number,
            url: route('invoices.show', $invoice),
            issueDate: (string) $invoice->issue_date,
            dueDate: (string) $invoice->due_date,
            currency: $invoice->currency,
            total: $invoice->total,
            lines: $withLines ? array_values($invoice->lines->map(fn (InvoiceLine $line): EntryLine => $this->line($line->description, $line->quantity, $line))->all()) : [],
        );
    }

    private function creditNoteEntry(Invoice $invoice, CreditNote $note, bool $withLines = true): CreditNoteEntry
    {
        return new CreditNoteEntry(
            number: $note->number,
            reference: "Credit for {$invoice->number} (CRM {$note->id})",
            issueDate: $note->issue_date,
            currency: $note->currency,
            total: $note->total,
            lines: $withLines ? array_values($note->lines->map(fn (CreditNoteLine $line): EntryLine => $this->line($line->description, '1', $line))->all()) : [],
        );
    }

    /**
     * @param  numeric-string  $quantity
     */
    private function line(string $description, string $quantity, InvoiceLine|CreditNoteLine $line): EntryLine
    {
        $taxRate = $this->choices->tax_rates[$line->tax_rate_key]
            ?? throw new AccountingRefused(__('Choose the :system tax rate for ":name" in the accounting settings.', ['system' => $this->system->label(), 'name' => $line->tax_name]));

        return new EntryLine($description, $quantity, $line->net, $line->tax, $this->choices->sales_account ?? throw $this->accountMissing(), $taxRate);
    }

    private function customer(Invoice $invoice): Customer
    {
        $copy = $invoice->customer ?? [];
        $text = fn (string $key): ?string => is_string($copy[$key] ?? null) && trim($copy[$key]) !== '' ? trim($copy[$key]) : null;

        return new Customer(
            type: $invoice->company_id === null ? LinkType::Contact : LinkType::Company,
            id: $invoice->company_id ?? $invoice->contact_id,
            name: $text('display_name') ?? __('Customer :id', ['id' => (string) $invoice->contact_id]),
            email: $text('email'),
            phone: $text('phone'),
            addressLine1: $text('address_line1'),
            addressLine2: $text('address_line2'),
            locality: $text('locality'),
            region: $text('region'),
            postcode: $text('postcode'),
            countryCode: $text('country_code'),
            businessNumber: $invoice->company?->business_number,
        );
    }

    private function account(PaymentMethod $method): string
    {
        return $this->choices->accountFor($method) ?? throw $this->accountMissing();
    }

    private function accountMissing(): AccountingRefused
    {
        return new AccountingRefused(__('Choose the accounts in the accounting settings.'));
    }

    /**
     * What bookkeepers read on it, and how the CRM finds it again.
     */
    private function reference(LinkType $type, int $recordId, int $creditNoteId): string
    {
        return $type === LinkType::Refund ? "CRM refund {$recordId}-{$creditNoteId}" : "CRM {$type->value} {$recordId}";
    }

    private function ensureSameTotal(AccountingLink $link, Money $total, string $number): string
    {
        if ($link->external_id === null || $link->amount?->equals($total) !== true) {
            throw new AccountingRefused(__(':number comes to :there in :system, but to :here in the CRM. Correct it in :system.', [
                'number' => $number,
                'system' => $this->system->label(),
                'there' => $this->money->format($link->amount ?? Money::zero()),
                'here' => $this->money->format($total),
            ]));
        }

        return $link->external_id;
    }

    private function note(InvoicePlan $plan): ?string
    {
        $notes = [];

        if (! $plan->overpaid->isZero()) {
            $notes[] = __('The customer paid :amount more than the invoice asks for. Enter that amount in :system yourself.', ['amount' => $this->money->format($plan->overpaid), 'system' => $this->system->label()]);
        }

        if (! $plan->uncredited->isZero()) {
            $notes[] = __(':amount was given back without a credit note. Issue a credit note, or enter the refund in :system yourself.', ['amount' => $this->money->format($plan->uncredited), 'system' => $this->system->label()]);
        }

        return $notes === [] ? null : implode(' ', $notes);
    }

    private function day(CarbonImmutable $time): string
    {
        return $time->setTimezone($this->settings->get(RegionalSettings::class)->timezone)->toDateString();
    }

    private function link(LinkType $type, int $recordId, int $creditNoteId = 0, ?Invoice $invoice = null): AccountingLink
    {
        return AccountingLink::query()->firstOrNew([
            'system' => $this->system->key(),
            'organisation_id' => $this->organisation->id,
            'type' => $type,
            'record_id' => $recordId,
            'credit_note_id' => $creditNoteId,
        ], ['invoice_id' => $invoice?->id]);
    }

    /**
     * @return Builder<AccountingLink>
     */
    private function links(): Builder
    {
        return AccountingLink::query()->where('system', $this->system->key())->where('organisation_id', $this->organisation->id);
    }

    private function record(Invoice $invoice, SyncStatus $status, ?string $message, CarbonImmutable $startedAt): AccountingInvoice
    {
        $state = AccountingInvoice::query()->firstOrNew(['invoice_id' => $invoice->id]);

        if ($state->organisation_id !== $this->organisation->id) {
            $state->synced_at = null;
        }

        $state->fill([
            'system' => $this->system->key(),
            'organisation_id' => $this->organisation->id,
            'status' => $status,
            'message' => $message === null ? null : Str::limit($message, AccountingInvoice::MESSAGE_MAX - 3),
            'checked_at' => $startedAt,
            ...($status === SyncStatus::Synced ? ['synced_at' => $startedAt] : []),
        ])->save();

        return $state;
    }
}
