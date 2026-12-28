<?php

use App\Modules\Activities\Models\Activity;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Jobs\SendCustomerEmail;
use App\Modules\Communications\Mail\CustomerEmail;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    MoneyFixtures::business();
    Mail::fake();
    MessageTemplate::factory()->create(['key' => 'quote_sent', 'subject' => 'Quote {{quote.number}}', 'body' => 'Dear {{contact.full_name | "customer"}}, see {{quote.title}}.']);
    $this->quote = MoneyFixtures::quote();
    $this->quote->contact->update(['email' => 'pat@example.com']);
});

/**
 * @param  array<string, mixed>  $values
 */
function quoteMessage(Quote $quote, array $values = []): CustomerMessage
{
    return app(SendCustomerMessage::class)->handle(new OutgoingMessage(...['template' => 'quote_sent', 'contact' => $quote->contact->refresh(), 'subject' => $quote, 'context' => $quote->deal, ...$values]));
}

it('sends a message once when the same key is used again', function () {
    $first = quoteMessage($this->quote, ['idempotencyKey' => 'quote:1']);
    $second = quoteMessage($this->quote, ['idempotencyKey' => 'quote:1']);
    quoteMessage($this->quote, ['idempotencyKey' => 'quote:2']);

    expect($second->id)->toBe($first->id)
        ->and(CustomerMessage::query()->count())->toBe(2)
        ->and($first->refresh())->status->toBe(MessageStatus::Sent)->to_address->toBe('pat@example.com')->subject->toBe("Quote {$this->quote->number}");
    Mail::assertSentCount(2);
});

it('sends nothing when what it belongs to is rolled back', function () {
    try {
        DB::transaction(function (): void {
            quoteMessage($this->quote);
            throw new RuntimeException('The quote could not be saved.');
        });
    } catch (RuntimeException) {
    }

    Mail::assertNothingSent();
    expect(CustomerMessage::query()->count())->toBe(0);
});

it('keeps why a message was not sent', function (Closure $change, string $reason) {
    $change($this->quote);

    expect(quoteMessage($this->quote))->status->toBe(MessageStatus::Skipped)->error->toBe($reason);
    Mail::assertNothingSent();
})->with([
    'no address' => [fn (Quote $quote) => $quote->contact->update(['email' => null]), 'The contact has no email address.'],
    'switched off' => [fn () => MessageTemplate::query()->update(['is_active' => false]), 'The message template is switched off or has no text.'],
    'no text' => [fn () => MessageTemplate::query()->delete(), 'The message template is switched off or has no text.'],
]);

it('prints what a customer or colleague typed as text', function () {
    $this->quote->update(['title' => '<script>alert(1)</script> [win](https://evil.example)']);

    $message = quoteMessage($this->quote, ['note' => '<b>Hi</b>']);

    expect($message->html)
        ->not->toContain('<script>alert')
        ->not->toContain('href="https://evil.example"')
        ->not->toContain('<b>Hi</b>')
        ->toContain('&lt;b&gt;Hi&lt;/b&gt;');
});

it('sends an email once when its job runs twice', function () {
    $message = quoteMessage($this->quote);
    (new SendCustomerEmail($message->id))->handle();

    Mail::assertSent(CustomerEmail::class, 1);
});

it('says on the timeline that a message was sent, about the right customer', function () {
    $message = quoteMessage($this->quote);

    expect(Activity::query()->where('type', SendCustomerMessage::EMAIL_SENT)->sole())
        ->contact_id->toBe($this->quote->contact_id)
        ->context_id->toEqual($this->quote->deal_id)
        ->and($message->context_id)->toEqual($this->quote->deal_id);
});
