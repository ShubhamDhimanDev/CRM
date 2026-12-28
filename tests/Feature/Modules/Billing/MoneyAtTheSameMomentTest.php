<?php

use App\Modules\Billing\Actions\IssueInvoice;
use App\Modules\Billing\Actions\VoidInvoice;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalogue\Actions\ApplyPriceChange;
use App\Modules\Catalogue\Enums\PriceOperation;
use App\Modules\Catalogue\Enums\PriceTarget;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\CataloguePriceChange;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Payments\Actions\HandleGatewayEvent;
use App\Modules\Payments\Actions\RecordManualPayment;
use App\Modules\Payments\Actions\RefundPayment;
use App\Modules\Payments\Data\PaymentEntry;
use App\Modules\Payments\Data\RefundEntry;
use App\Modules\Payments\Enums\GatewayEventType;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Actions\NextNumber;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Quotes\Actions\AcceptQuote;
use App\Modules\Quotes\Data\QuoteAcceptance;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;
use Tests\Feature\Modules\Payments\Fixtures\FakeGateway;
use Tests\Feature\Modules\Platform\Fixtures\CommittedData;
use Tests\Feature\Modules\Platform\Fixtures\SameMoment;

/*
| Two customers, clicks or webhooks at the same moment (TASK-0115). Each job
| runs in a process of its own against MariaDB or MySQL. On SQLite, which has
| one writer, these tests are left out.
*/

beforeEach(function () {
    if (! SameMoment::isPossible()) {
        $this->markTestSkipped('Needs MariaDB or MySQL, and the PHP extensions pcntl and posix.');
    }

    CommittedData::begin();
    MoneyFixtures::business();
    Storage::fake('local');
    Mail::fake();
    FakeGateway::register();
});

afterEach(fn () => CommittedData::end());

it('numbers documents without gaps or duplicates, also when some fail', function () {
    $take = function (): array {
        $numbers = [];

        foreach (range(1, 12) as $round) {
            try {
                $numbers[] = DB::transaction(function () use ($round): string {
                    $number = app(NextNumber::class)->handle(Invoice::NUMBER_SEQUENCE);

                    return $round % 4 === 0 ? throw new RuntimeException('The document could not be saved.') : $number;
                }, attempts: 3);
            } catch (RuntimeException) {
            }
        }

        return $numbers;
    };

    $numbers = array_merge(...SameMoment::run(array_fill(0, 6, $take)));
    $counts = array_map(fn (string $number): int => (int) preg_replace('/^.*\D/', '', $number), $numbers);
    sort($counts);

    expect($counts)->toBe(range(1, 54));
});

it('issues an invoice once when the button is pressed twice', function () {
    $invoice = MoneyFixtures::invoice();
    $other = MoneyFixtures::invoice();
    $issue = fn (Invoice $invoice): Closure => fn () => app(IssueInvoice::class)->handle(null, $invoice)->number;

    $results = SameMoment::run([$issue($invoice), $issue($invoice), $issue($invoice), $issue($other)]);

    $numbers = [$invoice->refresh()->number, $other->refresh()->number];
    sort($numbers);
    expect(array_filter($results, fn (string $result): bool => str_contains($result, 'Only a draft can be issued')))->toHaveCount(2)
        ->and($numbers[0])->toEndWith('1')
        ->and($numbers[1])->toEndWith('2');
});

it('takes the balance of an invoice once when two people record it', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $pay = fn () => app(RecordManualPayment::class)->handle(null, $invoice, new PaymentEntry('100', 'bank_transfer', now()->toDateString()));

    $results = SameMoment::run([$pay, $pay, $pay]);

    expect(array_filter($results, is_int(...)))->toHaveCount(1)
        ->and(Payment::query()->count())->toBe(1)
        ->and($invoice->refresh())->status->toBe(InvoiceStatus::Paid)->amount_paid->storageValue()->toBe('100.0000');
});

it('records an online payment once when its webhook arrives several times at once', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $checkout = PaymentCheckout::factory()->create(['invoice_id' => $invoice->id]);
    $report = fn () => app(HandleGatewayEvent::class)->handle(FakeGateway::event(GatewayEventType::PaymentSucceeded, $checkout));

    $results = SameMoment::run([$report, $report, $report, $report]);

    expect($results)->toBe([true, true, true, true])
        ->and(Payment::query()->count())->toBe(1)
        ->and($invoice->refresh()->amount_paid->storageValue())->toBe('100.0000');
});

it('adds up two payments that arrive at once', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $jobs = array_map(function (int $number) use ($invoice): Closure {
        $checkout = PaymentCheckout::factory()->create(['invoice_id' => $invoice->id, 'amount' => '25.0000']);

        return fn () => app(HandleGatewayEvent::class)->handle(FakeGateway::event(GatewayEventType::PaymentSucceeded, $checkout, "payment_{$number}", '25.0000'));
    }, [1, 2, 3, 4]);

    expect(SameMoment::run($jobs))->toBe([true, true, true, true])
        ->and($invoice->refresh())->status->toBe(InvoiceStatus::Paid)->balance_due->isZero()->toBeTrue()->amount_paid->storageValue()->toBe('100.0000');
});

it('credits an invoice once when two people credit all of it', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $credit = fn () => MoneyFixtures::credit($invoice, '100')->id;

    $results = SameMoment::run([$credit, $credit, $credit]);

    expect(array_filter($results, is_int(...)))->toHaveCount(1)
        ->and(CreditNote::query()->count())->toBe(1)
        ->and($invoice->refresh())->status->toBe(InvoiceStatus::Credited)->credited_total->storageValue()->toBe('100.0000');
});

it('refunds a payment once when two people do it', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $payment = app(RecordManualPayment::class)->handle(null, $invoice, new PaymentEntry('100', 'bank_transfer', now()->toDateString()));
    MoneyFixtures::credit($invoice, '60');
    $refund = fn () => app(RefundPayment::class)->handle(null, $payment, new RefundEntry('60', 'bank_transfer', now()->toDateString()))->id;

    $results = SameMoment::run([$refund, $refund, $refund]);

    expect(array_filter($results, is_int(...)))->toHaveCount(1)
        ->and(PaymentRefund::query()->count())->toBe(1)
        ->and($invoice->refresh())->refunded_total->storageValue()->toBe('60.0000')->balance_due->isZero()->toBeTrue();
});

it('loses no money when an invoice is credited while it is paid', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $checkout = PaymentCheckout::factory()->create(['invoice_id' => $invoice->id]);

    $results = SameMoment::run([
        fn () => app(HandleGatewayEvent::class)->handle(FakeGateway::event(GatewayEventType::PaymentSucceeded, $checkout)),
        fn () => MoneyFixtures::credit($invoice, '100')->id,
    ]);

    expect($results[0])->toBeTrue()->and($results[1])->toBeInt()
        ->and($invoice->refresh())->status->toBe(InvoiceStatus::Credited)->balance_due->storageValue()->toBe('-100.0000');
});

it('loses no money when an invoice is voided while it is paid', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $checkout = PaymentCheckout::factory()->create(['invoice_id' => $invoice->id]);

    [$paid, $void] = SameMoment::run([
        fn () => app(HandleGatewayEvent::class)->handle(FakeGateway::event(GatewayEventType::PaymentSucceeded, $checkout)),
        fn () => app(VoidInvoice::class)->handle(null, $invoice, 'Mistake'),
    ]);

    // Whoever was first: the money is on the invoice, and only an unpaid one can be voided.
    expect($paid)->toBeTrue()
        ->and(Payment::query()->count())->toBe(1)
        ->and($invoice->refresh())
        ->status->toBe($void === $invoice->id ? InvoiceStatus::Void : InvoiceStatus::Paid)
        ->amount_paid->storageValue()->toBe('100.0000');
});

it('accepts one of two quotes when both are accepted at once', function () {
    $deal = Deal::factory()->create();
    $quotes = Quote::factory()->count(2)->forDeal($deal)->sent()->totalling('100.0000')->create();
    $accept = fn (Quote $quote): Closure => fn () => app(AcceptQuote::class)->handle($quote, new QuoteAcceptance('Pat', '127.0.0.1', 'Test'));

    SameMoment::run([$accept($quotes[0]), $accept($quotes[1]), $accept($quotes[0]), $accept($quotes[1])]);

    expect(Quote::query()->pluck('status')->map(fn (QuoteStatus $status): string => $status->value)->sort()->values()->all())->toBe(['accepted', 'superseded'])
        ->and(AuditLog::query()->where('event', 'quotes.quote.accepted')->count())->toBe(1);
});

it('starts one price change when two people press the button', function () {
    CatalogueItem::factory()->priced('100.0000')->create();
    $user = MoneyFixtures::user(DefaultRole::Admin);
    $start = fn () => app(ApplyPriceChange::class)->handle($user, [], '', PriceTarget::Sell, PriceOperation::Percent, '10', null);

    SameMoment::run([$start, $start, $start]);

    expect(CataloguePriceChange::query()->count())->toBe(1)
        ->and(CatalogueItem::query()->sole()->sell_price->storageValue())->toBe('110.0000');
});

it('sends a message once when two workers send it at once', function () {
    $quote = MoneyFixtures::quote();
    $send = fn () => app(SendCustomerMessage::class)->handle(new OutgoingMessage('quote_sent', $quote, $quote->contact, idempotencyKey: 'quote:1'));

    $results = SameMoment::run([$send, $send, $send]);

    expect(CustomerMessage::query()->count())->toBe(1)->and(array_unique($results))->toHaveCount(1);
});
