<?php

use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Mail\CustomerEmail;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Platform\Actions\RenderDocument;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\PublicLink;
use App\Modules\Platform\Models\Setting;
use App\Modules\Quotes\Actions\SendQuote;
use App\Modules\Quotes\Documents\QuoteDocument;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    MoneyFixtures::business();
    Storage::fake('local');
    Mail::fake();
    MessageTemplate::factory()->create(['key' => 'quote_sent', 'subject' => 'Quote {{quote.number}}', 'body' => 'See {{quote.accept_url}}']);
    $this->user = MoneyFixtures::user(DefaultRole::Admin);
});

it('stores the PDF, emails it with the link and dates the quote', function () {
    $quote = MoneyFixtures::quote();

    $this->actingAs($this->user)->post(route('quotes.send', $quote), ['message' => 'As we <b>discussed</b>.'])
        ->assertRedirect(route('quotes.show', $quote))
        ->assertSessionHasNoErrors();

    $quote->refresh();
    $link = PublicLink::query()->sole();
    $message = CustomerMessage::query()->sole();

    expect($quote)
        ->status->toBe(QuoteStatus::Sent)
        ->issue_date->toStartWith(now()->toDateString())
        ->valid_until->not->toBeNull()
        ->and(Storage::disk('local')->get($quote->pdf_path))->toStartWith('%PDF-')
        ->and($link->subject->is($quote))->toBeTrue()
        ->and($link->expires_at->toDateString())->toBe(now()->parse($quote->valid_until)->addDays(30)->toDateString())
        ->and($message)
        ->status->toBe(MessageStatus::Sent)
        ->to_address->toBe($quote->contact->email)
        ->subject->toBe("Quote {$quote->number}")
        ->sent_by->toBe($this->user->id)
        ->attachments->toEqual([['path' => $quote->pdf_path, 'name' => "{$quote->number}.pdf"]])
        ->and($message->body)->toContain($link->url())
        ->and($message->html)->toContain('As we &lt;b&gt;discussed&lt;/b&gt;.')->not->toContain('<b>discussed</b>');
    Mail::assertSent(CustomerEmail::class, 1);
});

it('leaves the draft alone when it cannot be sent', function (Closure $break, string $field) {
    $quote = MoneyFixtures::quote();
    $break($quote);

    $this->actingAs($this->user)->post(route('quotes.send', $quote))->assertSessionHasErrors($field);

    expect($quote->refresh()->status)->toBe(QuoteStatus::Draft)
        ->and(PublicLink::query()->count())->toBe(0)
        ->and(CustomerMessage::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'no lines' => [fn (Quote $quote) => $quote->lines()->delete(), 'lines'],
    'closed deal' => [fn (Quote $quote) => $quote->deal()->update(['status' => 'won']), 'deal'],
    'PDF that fails' => [fn () => test()->mock(RenderDocument::class)->shouldReceive('handle')->andThrow(new RuntimeException('No font.')), 'quote'],
]);

it('sends no quote that changed while its PDF was made', function () {
    $quote = MoneyFixtures::quote();
    Storage::shouldReceive('disk')->never();
    $changed = false;
    // The PDF is ready when the deal is locked.
    DB::connection()->beforeExecuting(function (string $query) use ($quote, &$changed): void {
        if (! $changed && preg_match('/^select \* from .deals. where .* limit 1/', $query) === 1 && DB::transactionLevel() > 1) {
            $changed = true;
            $quote->newQuery()->whereKey($quote->id)->update(['title' => 'Another title']);
        }
    });

    $this->actingAs($this->user)->post(route('quotes.send', $quote))->assertSessionHasErrors('quote');

    expect($changed)->toBeTrue()->and($quote->refresh()->status)->toBe(QuoteStatus::Draft);
});

it('counts a quote as sent when only its email could not go out', function (Closure $break, string $reason) {
    $quote = MoneyFixtures::quote();
    $break($quote);

    $this->actingAs($this->user)->post(route('quotes.send', $quote))->assertSessionHasNoErrors();

    expect($quote->refresh()->status)->toBe(QuoteStatus::Sent)
        ->and(CustomerMessage::query()->sole())->status->toBe(MessageStatus::Skipped)->error->toContain($reason);
    Mail::assertNothingSent();
})->with([
    'no email address' => [fn (Quote $quote) => $quote->contact()->update(['email' => null, 'email_normalized' => null]), 'no email address'],
    'template switched off' => [fn () => MessageTemplate::query()->update(['is_active' => false]), 'switched off'],
]);

it('sends the same PDF and link again', function () {
    $quote = MoneyFixtures::quote();
    $this->actingAs($this->user)->post(route('quotes.send', $quote));
    $before = [$quote->refresh()->pdf_path, PublicLink::query()->sole()->url()];

    $this->post(route('quotes.resend', $quote))->assertSessionHasNoErrors();

    expect([$quote->refresh()->pdf_path, PublicLink::query()->sole()->url()])->toBe($before)
        ->and(CustomerMessage::query()->count())->toBe(2);
});

it('sends again only while the quote can be accepted', function (Closure $change) {
    $quote = MoneyFixtures::quote();
    $this->actingAs($this->user)->post(route('quotes.send', $quote));
    $change($quote->refresh());

    $this->post(route('quotes.resend', $quote))->assertSessionHasErrors('quote');

    expect(CustomerMessage::query()->count())->toBe(1);
})->with([
    'expired' => [fn (Quote $quote) => $quote->update(['valid_until' => now()->subDay()->toDateString()])],
    'accepted' => [fn (Quote $quote) => $quote->update(['status' => QuoteStatus::Accepted])],
    'without its PDF' => [fn (Quote $quote) => Storage::disk('local')->delete($quote->pdf_path)],
]);

it('replaces the old version and ends its link when the new one is sent', function () {
    $quote = MoneyFixtures::quote();
    $this->actingAs($this->user)->post(route('quotes.send', $quote));
    $oldLink = PublicLink::query()->sole();
    $reminder = ScheduledAction::factory()->forSubject($quote)->create();
    $this->post(route('quotes.revise', $quote));
    $revision = Quote::query()->where('revised_from_id', $quote->id)->sole();

    $this->post(route('quotes.send', $revision))->assertSessionHasNoErrors();

    expect($quote->refresh()->status)->toBe(QuoteStatus::Superseded)
        ->and($revision->refresh()->status)->toBe(QuoteStatus::Sent)
        ->and($oldLink->refresh()->revoked_at)->not->toBeNull()
        ->and($reminder->refresh()->status)->toBe(ScheduledActionStatus::Cancelled);
});

it('moves the deal forward to the stage for sent quotes, never back', function (int $from, int $to) {
    $pipeline = Pipeline::factory()->create();
    $stages = [
        PipelineStage::factory()->create(['pipeline_id' => $pipeline->id, 'position' => 0]),
        PipelineStage::factory()->create(['pipeline_id' => $pipeline->id, 'position' => 1, 'purpose' => SendQuote::STAGE_PURPOSE]),
        PipelineStage::factory()->create(['pipeline_id' => $pipeline->id, 'position' => 2]),
    ];
    $deal = Deal::factory()->inStage($stages[$from])->create();

    $this->actingAs($this->user)->post(route('quotes.send', MoneyFixtures::quote($deal)))->assertSessionHasNoErrors();

    expect($deal->refresh()->stage_id)->toBe($stages[$to]->id);
})->with(['from an earlier stage' => [0, 1], 'from a later stage' => [2, 2]]);

it('dates the quote in the install timezone', function () {
    Setting::query()->delete();
    MoneyFixtures::business(timezone: 'Australia/Sydney');
    $this->travelTo('2026-06-15 20:00:00');
    $quote = MoneyFixtures::quote();

    $this->actingAs($this->user)->post(route('quotes.send', $quote));

    expect($quote->refresh()->issue_date)->toStartWith('2026-06-16');
});

it('never puts a cost price in the document the customer gets', function () {
    $quote = MoneyFixtures::quote(Deal::factory()->for(Contact::factory())->create());
    $data = app(QuoteDocument::class)->data($quote->load('lines'));

    expect(json_encode($data))->not->toContain('37.13');
});
