<?php

namespace Tests\Feature\Modules\Accounting\Fixtures;

use App\Modules\Accounting\Data\Settings\AccountingSyncSettings;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Models\IntegrationApp;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Models\Setting;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * A Xero that keeps what it is sent, made from Xero's documentation. It
 * refuses what the real one refuses: a number twice, more money than is due,
 * voiding what still has payments. Nothing is sent to Xero.
 */
final class FakeXero
{
    /** @var array<string, array<string, mixed>> */
    public array $contacts = [];

    /** @var array<string, array<string, mixed>> */
    public array $invoices = [];

    /** @var array<string, array<string, mixed>> */
    public array $creditNotes = [];

    /** @var array<string, array<string, mixed>> */
    public array $payments = [];

    /** @var array<string, array{credit: string, invoice: string, amount: Money}> */
    public array $allocations = [];

    /** @var list<string> `PUT Invoices` and so on, without reads */
    public array $writes = [];

    /** @var array<string, array{0: array<string, mixed>, 1: int}> */
    private array $answers = [];

    /** @var list<array{0: string, 1: string}> */
    private array $troubles = [];

    /** @var array<string, array{0: int, 1: array<string, mixed>, 2: array<string, string>}> */
    private array $refusals = [];

    public string $organisation = 'org-1';

    public static function start(): self
    {
        $xero = new self;
        Http::preventStrayRequests();
        Http::fake(['https://api.xero.com/*' => $xero->answer(...)]);

        return $xero;
    }

    /**
     * A connected organisation, with the sync on.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function connect(array $settings = [], string $organisation = 'org-1'): IntegrationConnection
    {
        self::app();
        self::settings(['organisation_id' => $organisation, ...$settings]);

        return IntegrationConnection::factory()->forProvider('xero')
            ->withCredentials(['access_token' => 'token-1', 'refresh_token' => 'refresh-1'])
            ->create(['external_account_id' => $organisation, 'label' => 'Demo Company', 'token_expires_at' => now()->addMinutes(30)]);
    }

    public static function app(): void
    {
        $app = new IntegrationApp(['provider' => 'xero', 'settings' => ['client_id' => 'client-1']]);
        $app->setCredentials(new Credentials(['client_secret' => 'secret-1']));
        $app->save();
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public static function settings(array $settings = []): void
    {
        Setting::query()->where('group', AccountingSyncSettings::group())->delete();
        Setting::factory()->forGroup(AccountingSyncSettings::class, [
            'enabled' => true,
            'organisation_id' => 'org-1',
            'sync_from' => '2020-01-01',
            'sales_account' => '200',
            'payment_account' => 'bank-1',
            'payment_accounts' => ['online' => 'clearing-1'],
            'tax_rates' => ['gst' => 'OUTPUT', 'exempt' => 'EXEMPTOUTPUT'],
            ...$settings,
        ])->create();
        app(Settings::class)->forget();
    }

    /**
     * The next call of this kind is carried out, but its answer gets lost.
     */
    public function loseAnswerOf(string $call): void
    {
        $this->troubles[] = ['lost', $call];
    }

    /**
     * The next call of this kind never arrives.
     */
    public function breakOn(string $call): void
    {
        $this->troubles[] = ['broken', $call];
    }

    /**
     * Every call of this kind gets this answer until `accept()`.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    public function refuse(string $call, int $status, array $body = [], array $headers = []): void
    {
        $this->refusals[$call] = [$status, $body, $headers];
    }

    public function accept(): void
    {
        $this->refusals = [];
    }

    /**
     * @return array<string, mixed>
     */
    public static function problem(string $message): array
    {
        return ['ErrorNumber' => 10, 'Type' => 'ValidationException', 'Message' => 'A validation exception occurred', 'Elements' => [['ValidationErrors' => [['Message' => $message]]]]];
    }

    /**
     * @return array<string, mixed>
     */
    public function invoice(string $number): array
    {
        return $this->shown('invoices', (string) array_key_first(array_filter($this->invoices, fn (array $invoice): bool => $invoice['InvoiceNumber'] === $number)));
    }

    private function answer(Request $request): PromiseInterface
    {
        expect($request->header('xero-tenant-id'))->toBe([$this->organisation]);

        $path = Str::before(Str::after($request->url(), '/api.xro/2.0/'), '?');
        $parts = explode('/', $path);
        $call = $request->method().' '.implode('/', array_filter([$parts[0], $parts[2] ?? null]));
        $trouble = $this->troubles[0] ?? null;

        if ($trouble !== null && $trouble[1] === $call && array_shift($this->troubles) !== null && $trouble[0] === 'broken') {
            throw new ConnectionException('Timed out');
        }

        if (isset($this->refusals[$call])) {
            [$status, $body, $headers] = $this->refusals[$call];

            return Http::response($body, $status, $headers);
        }

        $key = $request->header('Idempotency-Key')[0] ?? null;

        if ($request->method() !== 'GET' && ($key === null || ! isset($this->answers[$key]))) {
            $this->writes[] = $call;
        }

        [$body, $status] = $this->answers[$key] ?? $this->carryOut($request, $parts);

        if ($key !== null) {
            $this->answers[$key] = [$body, $status];
        }

        return $trouble !== null && $trouble[1] === $call ? throw new ConnectionException('Timed out') : Http::response($body, $status);
    }

    /**
     * @param  non-empty-list<string>  $parts
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function carryOut(Request $request, array $parts): array
    {
        [$collection, $id] = [$parts[0], $parts[1] ?? null];
        $store = lcfirst($collection);
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return match (true) {
            $collection === 'Organisation' => [['Organisations' => [['Name' => 'Demo Company']]], 200],
            $collection === 'Accounts' => [['Accounts' => self::ACCOUNTS], 200],
            $collection === 'TaxRates' => [['TaxRates' => self::TAX_RATES], 200],
            isset($parts[2]) => $this->allocation($request, (string) $id, $parts[3] ?? null),
            $request->method() === 'GET' && $id !== null => isset($this->{$store}[$id]) ? [[$collection => [$this->shown($store, $id)]], 200] : [['Message' => 'Not found'], 404],
            $request->method() === 'GET' => [[$collection => $this->listed($store, $query)], 200],
            $request->method() === 'PUT' => $this->create($collection, $store, $request->data()[$collection][0]),
            default => $this->change($collection, $store, (string) $id, $request->data()),
        };
    }

    /**
     * @param  array<array-key, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function listed(string $store, array $query): array
    {
        $matches = match ($store) {
            'contacts' => fn (array $contact): bool => str_contains(mb_strtolower(implode(' ', array_filter([$contact['Name'], $contact['ContactNumber'] ?? null]))), mb_strtolower((string) $query['searchTerm'])),
            'invoices' => fn (array $invoice): bool => $invoice['InvoiceNumber'] === $query['InvoiceNumbers'],
            default => fn (array $note): bool => $query['where'] === "CreditNoteNumber==\"{$note['CreditNoteNumber']}\"",
        };
        $ids = array_keys(array_filter($this->{$store}, $matches));

        // Lists leave out the details, as Xero's do.
        return array_map(fn (string $id): array => array_diff_key($this->shown($store, $id), ['Url' => 0, 'LineItems' => 0, 'Payments' => 0]), $ids);
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function create(string $collection, string $store, array $record): array
    {
        $idKey = Str::singular($collection).'ID';
        $problem = match ($store) {
            'contacts' => $this->hasOther('contacts', 'Name', $record['Name']) ? 'The contact name must be unique across all active contacts.' : null,
            'invoices' => $this->hasOther('invoices', 'InvoiceNumber', $record['InvoiceNumber']) ? 'Invoice # must be unique.' : null,
            'payments' => Money::of((string) $record['Amount'])->compare($this->left($record)) > 0 ? 'Payment amount exceeds the amount outstanding on this document' : null,
            default => null,
        };

        if ($problem !== null) {
            return [self::problem($problem), 400];
        }

        $id = $store.'-'.(count($this->{$store}) + 1);
        $this->{$store}[$id] = [...$record, $idKey => $id, ...($store === 'contacts' ? [] : ['Status' => $record['Status'] ?? 'AUTHORISED'])];

        return [[$collection => [$this->shown($store, $id)]], 200];
    }

    /**
     * @param  array<string, mixed>  $change
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function change(string $collection, string $store, string $id, array $change): array
    {
        $isUsed = in_array($store, ['invoices', 'creditNotes'], true) && $this->applied($store, $id) !== [];

        if ($isUsed || in_array($this->{$store}[$id]['Status'] ?? null, ['VOIDED', 'DELETED'], true)) {
            return [self::problem($isUsed ? 'This document cannot be edited as it has a payment or credit note allocated to it.' : 'This document cannot be edited.'), 400];
        }

        $this->{$store}[$id] = [...$this->{$store}[$id], ...$change];

        return [[$collection => [$this->shown($store, $id)]], 200];
    }

    /**
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function allocation(Request $request, string $creditNoteId, ?string $id): array
    {
        if ($request->method() === 'DELETE') {
            if (! isset($this->allocations[(string) $id])) {
                return [self::problem('Not found'), 400];
            }

            unset($this->allocations[(string) $id]);

            return [['Allocations' => [['AllocationID' => $id, 'IsDeleted' => true]]], 200];
        }

        $sent = $request->data()['Allocations'][0];
        $invoiceId = $sent['Invoice']['InvoiceID'];
        $amount = Money::of((string) $sent['Amount']);

        if ($amount->compare($this->left(['Invoice' => ['InvoiceID' => $invoiceId]])) > 0
            || $amount->compare($this->left(['CreditNote' => ['CreditNoteID' => $creditNoteId]])) > 0
            || $this->invoices[$invoiceId]['Contact']['ContactID'] !== $this->creditNotes[$creditNoteId]['Contact']['ContactID']) {
            return [self::problem('The credit note cannot be allocated.'), 400];
        }

        $id = 'allocation-'.(count($this->answers) + 1);
        $this->allocations[$id] = ['credit' => $creditNoteId, 'invoice' => $invoiceId, 'amount' => $amount];

        return [['Allocations' => [['AllocationID' => $id, ...$sent]]], 200];
    }

    /**
     * What is still due on an invoice, or left on a credit note.
     *
     * @param  array<string, mixed>  $on
     */
    private function left(array $on): Money
    {
        [$store, $id] = isset($on['Invoice']) ? ['invoices', $on['Invoice']['InvoiceID']] : ['creditNotes', $on['CreditNote']['CreditNoteID']];

        return array_reduce($this->applied($store, $id), fn (Money $left, Money $amount): Money => $left->minus($amount), $this->total($this->{$store}[$id]));
    }

    /**
     * @return list<Money>
     */
    private function applied(string $store, string $id): array
    {
        $payments = array_filter($this->payments, fn (array $payment): bool => $payment['Status'] === 'AUTHORISED'
            && ($store === 'invoices' ? $payment['Invoice']['InvoiceID'] ?? null : $payment['CreditNote']['CreditNoteID'] ?? null) === $id);
        $allocations = array_filter($this->allocations, fn (array $allocation): bool => $allocation[$store === 'invoices' ? 'invoice' : 'credit'] === $id);

        return [
            ...array_values(array_map(fn (array $payment): Money => Money::of((string) $payment['Amount']), $payments)),
            ...array_values(array_column($allocations, 'amount')),
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function total(array $document): Money
    {
        return array_reduce($document['LineItems'], fn (Money $total, array $line): Money => $total->plus(Money::of((string) $line['LineAmount']))->plus(Money::of((string) $line['TaxAmount'])), Money::zero());
    }

    /**
     * As Xero shows one record on its own.
     *
     * @return array<string, mixed>
     */
    private function shown(string $store, string $id): array
    {
        $record = $this->{$store}[$id];

        if (! in_array($store, ['invoices', 'creditNotes'], true)) {
            return $record;
        }

        $on = $store === 'invoices' ? 'Invoice.InvoiceID' : 'CreditNote.CreditNoteID';
        $left = $this->left($store === 'invoices' ? ['Invoice' => ['InvoiceID' => $id]] : ['CreditNote' => ['CreditNoteID' => $id]]);

        return [
            ...$record,
            'Total' => (float) $this->total($record)->storageValue(),
            'AmountDue' => (float) $left->storageValue(),
            'Payments' => array_values(array_filter($this->payments, fn (array $payment): bool => $payment['Status'] === 'AUTHORISED' && data_get($payment, $on) === $id)),
            'Allocations' => collect($this->allocations)->where($store === 'invoices' ? 'invoice' : 'credit', $id)
                ->map(fn (array $allocation, string $key): array => ['AllocationID' => $key, 'Amount' => (float) $allocation['amount']->storageValue(), 'Invoice' => ['InvoiceID' => $allocation['invoice']]])->values()->all(),
        ];
    }

    private function hasOther(string $store, string $key, string $value): bool
    {
        return array_any($this->{$store}, fn (array $record): bool => mb_strtolower($record[$key]) === mb_strtolower($value) && ($record['Status'] ?? null) !== 'VOIDED');
    }

    private const array ACCOUNTS = [
        ['AccountID' => 'bank-1', 'Code' => '090', 'Name' => 'Business Bank', 'Type' => 'BANK', 'Class' => 'ASSET', 'Status' => 'ACTIVE', 'EnablePaymentsToAccount' => false],
        ['AccountID' => 'clearing-1', 'Code' => '615', 'Name' => 'Card clearing', 'Type' => 'CURRENT', 'Class' => 'ASSET', 'Status' => 'ACTIVE', 'EnablePaymentsToAccount' => true],
        ['AccountID' => 'sales-1', 'Code' => '200', 'Name' => 'Sales', 'Type' => 'REVENUE', 'Class' => 'REVENUE', 'Status' => 'ACTIVE', 'EnablePaymentsToAccount' => false],
        ['AccountID' => 'old-1', 'Code' => '201', 'Name' => 'Old sales', 'Type' => 'REVENUE', 'Class' => 'REVENUE', 'Status' => 'ARCHIVED', 'EnablePaymentsToAccount' => false],
    ];

    private const array TAX_RATES = [
        ['Name' => 'GST on Income', 'TaxType' => 'OUTPUT', 'EffectiveRate' => 10.0, 'Status' => 'ACTIVE', 'CanApplyToRevenue' => true],
        ['Name' => 'GST Free Income', 'TaxType' => 'EXEMPTOUTPUT', 'EffectiveRate' => 0.0, 'Status' => 'ACTIVE', 'CanApplyToRevenue' => true],
        ['Name' => 'GST on Expenses', 'TaxType' => 'INPUT', 'EffectiveRate' => 10.0, 'Status' => 'ACTIVE', 'CanApplyToRevenue' => false],
    ];
}
