<?php

use App\Modules\Billing\Data\Settings\InvoicingSettings;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Listeners\CreateInvoiceForWonDeal;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Communications\Mail\CustomerEmail;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Pipelines\Actions\MarkDealWon;
use App\Modules\Pipelines\Events\DealWon;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Setting;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Models\QuoteLine;
use App\Modules\Scheduling\Events\JobCompleted;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    MoneyFixtures::business();
    Storage::fake('local');
    Mail::fake();
    $this->user = MoneyFixtures::user(DefaultRole::Accounts);
});

/**
 * A won deal at the value of its accepted quote over 100.00.
 */
function wonDealWithQuote(string $value = '100.0000'): Deal
{
    $deal = Deal::factory()->won()->withValue($value)->create();
    $quote = Quote::factory()->forDeal($deal)->accepted()->totalling('100.0000')->create();
    QuoteLine::factory()->create(['quote_id' => $quote->id]);

    return $deal;
}

function invoicing(string $trigger, string $mode): void
{
    Setting::factory()->forGroup(InvoicingSettings::class, ['trigger' => $trigger, 'auto_mode' => $mode])->create();
}

it('writes one line at the deal value when no quote was accepted, to be reviewed', function (?string $value, string $total) {
    $deal = Deal::factory()->create(['title' => 'Fleet tyres', 'value' => $value]);

    $this->actingAs($this->user)->post(route('invoices.store', $deal))->assertSessionHasNoErrors();

    $invoice = Invoice::query()->sole();
    expect($invoice)
        ->status->toBe(InvoiceStatus::Draft)
        ->number->toBeNull()
        ->needs_review->toBeTrue()
        ->total->storageValue()->toBe($total)
        ->balance_due->storageValue()->toBe($total)
        ->and($invoice->lines()->sole()->description)->toBe('Fleet tyres');
})->with(['with a value' => ['220.0000', '220.0000'], 'without one' => [null, '0.0000']]);

it('asks for a review when the deal is worth something else than its quote', function (string $value, bool $needsReview) {
    $this->actingAs($this->user)->post(route('invoices.store', wonDealWithQuote($value)));

    expect(Invoice::query()->sole())->needs_review->toBe($needsReview)->total->storageValue()->toBe('100.0000');
})->with(['same value' => ['100.0000', false], 'another value' => ['90.0000', true]]);

it('writes one automatic draft per won deal, however often the event comes', function () {
    $deal = Deal::factory()->withValue('100.0000')->for(Pipeline::factory()->withStages())->create();

    app(MarkDealWon::class)->handle($this->user, $deal, '100');
    app(CreateInvoiceForWonDeal::class)->handle(new DealWon($deal->id, null));

    expect(Invoice::query()->sole())->deal_id->toBe($deal->id)->origin->toBe('billing.trigger')->created_by->toBeNull();
});

it('writes no automatic invoice when told not to', function (Closure $setUp) {
    $setUp();

    event(new DealWon(wonDealWithQuote()->id, null));

    expect(Invoice::query()->count())->toBe(0);
})->with([
    'manual' => [fn () => invoicing('manual', 'draft')],
    'when a job is completed' => [fn () => invoicing('job_completed', 'draft')],
    'Billing switched off' => [function () {
        app(SetModuleEnabled::class)->handle(null, 'accounting', false);
        app(SetModuleEnabled::class)->handle(null, 'payments', false);
        app(SetModuleEnabled::class)->handle(null, 'billing', false);
    }],
]);

it('issues and sends by itself what needs no review', function (string $mode, InvoiceStatus $status, int $emails) {
    MessageTemplate::factory()->create(['key' => 'invoice_sent']);
    invoicing('deal_won', $mode);

    event(new DealWon(wonDealWithQuote()->id, null));

    expect(Invoice::query()->sole()->status)->toBe($status);
    Mail::assertSent(CustomerEmail::class, $emails);
})->with([
    'draft' => ['draft', InvoiceStatus::Draft, 0],
    'issue' => ['issue', InvoiceStatus::Issued, 0],
    'issue and send' => ['issue_and_send', InvoiceStatus::Sent, 1],
]);

it('never issues by itself what somebody has to review', function (string $value) {
    invoicing('deal_won', 'issue_and_send');

    event(new DealWon(wonDealWithQuote($value)->id, null));

    expect(Invoice::query()->sole())->status->toBe(InvoiceStatus::Draft)->needs_review->toBeTrue();
    Mail::assertNothingSent();
})->with(['another value' => '90.0000']);

it('alerts accounts of a draft to review and says why it was made', function (string $trigger, Closure $happen, string $reason) {
    $agent = MoneyFixtures::user(DefaultRole::Agent);
    invoicing($trigger, 'draft');

    $happen();

    expect(json_encode($this->user->notifications()->get()->pluck('data')->where('type_key', 'billing.invoice_review')->sole()))->toContain($reason)
        ->and($agent->notifications()->count())->toBe(0);
})->with([
    'a won deal' => ['deal_won', function (): void {
        event(new DealWon(Deal::factory()->won()->withValue('100.0000')->create(['title' => 'Fleet'])->id, null));
    }, 'Fleet was won.'],
    'a completed job on an open deal' => ['job_completed', function (): void {
        event(new JobCompleted(1, Deal::factory()->withValue('100.0000')->create(['title' => 'Fleet'])->id, null));
    }, 'A job for Fleet is done.'],
]);

it('changes only a draft', function () {
    $invoice = MoneyFixtures::issuedInvoice();

    $this->actingAs($this->user)->put(route('invoices.update', $invoice), ['lines' => []])->assertSessionHasErrors('invoice');
    $this->delete(route('invoices.destroy', $invoice))->assertSessionHasErrors('invoice');
    $this->get(route('invoices.edit', $invoice))->assertRedirect(route('invoices.show', $invoice));

    expect($invoice->refresh())->total->storageValue()->toBe('100.0000')->and($invoice->lines()->count())->toBe(1);
});

it('saves a draft with new totals and takes it out of review', function () {
    $invoice = MoneyFixtures::invoice();
    $invoice->update(['needs_review' => true]);
    $form = ['notes' => ' Thanks ', 'lines' => [MoneyFixtures::line(['quantity' => '2'])]];

    $preview = $this->actingAs($this->user)->postJson(route('invoices.calculate', $invoice), $form)->assertOk()->json('totals.total');
    $this->put(route('invoices.update', $invoice), $form)->assertSessionHasNoErrors();

    expect($invoice->refresh())
        ->needs_review->toBeFalse()
        ->notes->toBe('Thanks')
        ->total->storageValue()->toBe('220.0000')
        ->balance_due->storageValue()->toBe('220.0000')
        ->and($preview)->toBe('220.0000')
        ->and($invoice->lines()->count())->toBe(1);
});

it('discards a draft; an automatic one leaves a mark so that it does not come back', function () {
    $manual = MoneyFixtures::invoice();
    event(new DealWon(wonDealWithQuote()->id, null));
    $automatic = Invoice::query()->whereNotNull('origin')->sole();

    $this->actingAs($this->user)->delete(route('invoices.destroy', $manual))->assertSessionHasNoErrors();
    $this->delete(route('invoices.destroy', $automatic))->assertSessionHasNoErrors();
    event(new DealWon($automatic->deal_id, null));

    expect(Invoice::query()->sole())->id->toBe($automatic->id)->status->toBe(InvoiceStatus::Discarded)->total->isZero()->toBeTrue()
        ->and(InvoiceLine::query()->count())->toBe(0)
        ->and($this->get(route('invoices.index'))->inertiaProps('rows.data'))->toBe([]);
});
