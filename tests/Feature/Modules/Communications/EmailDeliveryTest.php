<?php

use App\Modules\Activities\Models\Activity;
use App\Modules\Automation\Data\ActionContext;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Automation\ContactReachable;
use App\Modules\Communications\Automation\SendCustomerMessageStep;
use App\Modules\Communications\Data\MessageAttachment;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Platform\Actions\StoreDocument;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    Storage::fake(StoreDocument::DISK);
    MoneyFixtures::business();
    MessageTemplate::factory()->create(['key' => 'quote_sent', 'subject' => 'Your quote', 'body' => 'Hello.']);
    $this->quote = MoneyFixtures::quote();
    $this->quote->contact->update(['email' => 'pat@example.com', 'email_normalized' => 'pat@example.com']);
});

describe('delivery', function () {
    beforeEach(function () {
        // A mail server that throws each of the errors in turn, then takes the email.
        $this->errors = $errors = new ArrayObject;
        Mail::extend('failing', fn (): AbstractTransport => new class($errors) extends AbstractTransport
        {
            /**
             * @param  ArrayObject<int, Throwable>  $errors
             */
            public function __construct(private readonly ArrayObject $errors)
            {
                parent::__construct();
            }

            protected function doSend(SentMessage $message): void
            {
                $first = array_key_first($this->errors->getArrayCopy());

                if ($first !== null) {
                    $error = $this->errors[$first];
                    unset($this->errors[$first]);

                    throw $error;
                }
            }

            public function __toString(): string
            {
                return 'failing://';
            }
        });
        config(['mail.mailers.failing' => ['transport' => 'failing'], 'mail.default' => 'failing', 'queue.default' => 'database']);

        $this->send = function (array $attachments = []): CustomerMessage {
            return app(SendCustomerMessage::class)->handle(new OutgoingMessage('quote_sent', $this->quote, $this->quote->contact, $this->quote->deal, attachments: $attachments));
        };
        $this->work = fn (): int => Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--queue' => QueueName::Notifications->value, '--memory' => 2048]);
        $this->waiting = fn (): int => DB::table('jobs')->where('queue', QueueName::Notifications->value)->count();
    });

    it('tries again after 1 and after 5 minutes', function () {
        $this->freezeSecond();
        $this->errors->append(new TransportException('Connection refused for user crm@acme.example'));
        $this->errors->append(new TransportException('Mailbox busy', 450));
        $message = ($this->send)();

        ($this->work)();
        expect($message->refresh()->status)->toBe(MessageStatus::Queued);

        $this->travel(59)->seconds();
        ($this->work)();
        expect($this->errors)->toHaveCount(1);

        $this->travel(1)->seconds();
        ($this->work)();
        expect($this->errors)->toHaveCount(0)
            ->and($message->refresh()->status)->toBe(MessageStatus::Queued);

        $this->travel(299)->seconds();
        ($this->work)();
        expect($message->refresh()->status)->toBe(MessageStatus::Queued);

        $this->travel(1)->seconds();
        ($this->work)();
        expect($message->refresh())
            ->status->toBe(MessageStatus::Sent)
            ->error->toBeNull()
            ->provider_message_id->not->toBeEmpty()
            ->and(($this->waiting)())->toBe(0)
            ->and(Activity::query()->where('type', SendCustomerMessage::EMAIL_NOT_SENT)->exists())->toBeFalse();
    });

    it('gives up after the third try and says why, without the words of the mail server', function (Throwable $error, string $reason) {
        foreach (range(1, 3) as $ignored) {
            $this->errors->append($error);
        }
        $message = ($this->send)();

        foreach (range(1, 3) as $ignored) {
            ($this->work)();
            $this->travel(10)->minutes();
        }

        expect($message->refresh())
            ->status->toBe(MessageStatus::Failed)
            ->error->toBe($reason)
            ->sent_at->toBeNull()
            ->and(($this->waiting)())->toBe(0)
            ->and(Activity::query()->where('type', SendCustomerMessage::EMAIL_NOT_SENT)->sole())
            ->summary->toBe("Email not delivered: Your quote. {$reason}")
            ->context_id->toEqual($this->quote->deal_id)
            ->and(DB::table('failed_jobs')->value('exception'))->not->toContain('crm@acme.example');
    })->with([
        'not reached' => [fn () => new TransportException('Connection refused for user crm@acme.example'), 'The mail server could not be reached.'],
        'refused' => [fn () => new TransportException('550 crm@acme.example may not send', 550), 'The mail server refused the email (code 550).'],
    ]);

    it('gives up at once when another try cannot help', function (Closure $arrange, array $attachments, string $reason) {
        $arrange->call($this);
        $message = ($this->send)($attachments);

        ($this->work)();

        expect($message->refresh())->status->toBe(MessageStatus::Failed)->error->toBe($reason)
            ->and(($this->waiting)())->toBe(0);
    })->with([
        'missing attachment' => [fn () => null, [new MessageAttachment('documents/quotes/2026/quote-1-Q-1.pdf', 'Q-1.pdf')], 'The attachment Q-1.pdf could not be found.'],
        'address that is none' => [fn () => $this->quote->contact->update(['email' => 'pat@@example.com']), [], 'The email address is not valid.'],
    ]);

    it('attaches the file under its own name', function () {
        Storage::disk(StoreDocument::DISK)->put('documents/quotes/2026/quote-1-Q-1.pdf', '%PDF-1.7');
        $sent = null;
        Event::listen(function (MessageSent $event) use (&$sent): void {
            $sent = $event->message;
        });

        ($this->send)([new MessageAttachment('documents/quotes/2026/quote-1-Q-1.pdf', 'Q-1.pdf')]);
        ($this->work)();

        expect($sent->getAttachments())->toHaveCount(1)
            ->and($sent->getAttachments()[0]->getFilename())->toBe('Q-1.pdf')
            ->and($sent->getAttachments()[0]->getBody())->toBe('%PDF-1.7')
            ->and($sent->getTo()[0]->getAddress())->toBe('pat@example.com');
    });
});

describe('the step of an automation rule', function () {
    beforeEach(function () {
        Mail::fake();
        $this->step = app(SendCustomerMessageStep::class);
        $this->mayRun = fn (string $template = 'quote_sent'): bool => $this->step->guard($this->quote->refresh(), ['template' => $template], []);
    });

    it('sends the message about the record once', function () {
        $context = new ActionContext('step:1', 'quotes.example', 'send', 'quotes.quote_sent', CarbonImmutable::now());

        $this->step->handle($this->quote, ['template' => 'quote_sent'], $context);
        $this->step->handle($this->quote, ['template' => 'quote_sent'], $context);

        expect(CustomerMessage::query()->sole())
            ->status->toBe(MessageStatus::Sent)
            ->to_address->toBe('pat@example.com')
            ->about_id->toEqual($this->quote->id)
            ->context_id->toEqual($this->quote->deal_id)
            ->sent_by->toBeNull();
    });

    it('runs only while the customer can get the message', function (Closure $arrange, string $template, bool $mayRun) {
        $arrange->call($this);

        expect(($this->mayRun)($template))->toBe($mayRun);
    })->with([
        'all is there' => [fn () => null, 'quote_sent', true],
        'no email address' => [fn () => $this->quote->contact->update(['email' => null, 'email_normalized' => null]), 'quote_sent', false],
        'text switched off' => [fn () => MessageTemplate::query()->update(['is_active' => false]), 'quote_sent', false],
        'a message about an invoice' => [fn () => MessageTemplate::factory()->create(['key' => 'invoice_overdue']), 'invoice_overdue', false],
    ]);

    it('offers the messages about the same kind of record', function () {
        $values = array_column($this->step->paramFields(['template' => 'invoice_overdue'])[0]->options, 'value');

        expect($values)->toContain('invoice_overdue', 'invoice_sent')->not->toContain('quote_sent');
    });
});

it('knows whether the customer of a record can be reached', function () {
    $condition = app(ContactReachable::class);
    expect($condition->passes($this->quote, [], []))->toBeTrue();

    $this->quote->contact->update(['email' => null, 'email_normalized' => null]);

    expect($condition->passes($this->quote->refresh(), [], []))->toBeFalse()
        ->and($condition->passes(Team::factory()->create(), [], []))->toBeFalse();
});
