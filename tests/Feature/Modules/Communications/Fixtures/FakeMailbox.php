<?php

namespace Tests\Feature\Modules\Communications\Fixtures;

use App\Models\User;
use App\Modules\Communications\Contracts\MailboxProvider;
use App\Modules\Communications\Data\EmailAddress;
use App\Modules\Communications\Data\EmailEnvelope;
use App\Modules\Communications\Data\FetchedEmail;
use App\Modules\Communications\Data\MailboxChanges;
use App\Modules\Communications\Data\MailboxPage;
use App\Modules\Communications\Data\OutgoingEmail;
use App\Modules\Communications\Data\SentEmail;
use App\Modules\Communications\Models\Mailbox;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * A mailbox service in memory. Emails are put in with `receive()`; the cursor
 * is the number of emails read.
 */
class FakeMailbox implements MailboxProvider
{
    public const string KEY = 'fake_mail';

    /**
     * @var array<string, FetchedEmail>
     */
    public array $emails = [];

    /**
     * @var list<OutgoingEmail>
     */
    public array $sent = [];

    /**
     * Ids whose text was asked for.
     *
     * @var list<string>
     */
    public array $opened = [];

    /**
     * Thrown by the next calls, in order: `send` or `changes`.
     *
     * @var array<string, list<Throwable>>
     */
    public array $failures = ['send' => [], 'changes' => []];

    public bool $isConnected = true;

    /**
     * Whether the service has forgotten the cursor of the CRM.
     */
    public bool $forgotCursor = false;

    /**
     * Whether an email is sent although the answer to it is lost.
     */
    public bool $sendsBeforeFailing = false;

    public static function register(): self
    {
        $fake = new self;
        app()->instance(self::class, $fake);
        app()->tag([self::class], MailboxProvider::class);

        return $fake;
    }

    public static function mailboxOf(User $user, string $address): Mailbox
    {
        return Mailbox::factory()->create(['user_id' => $user->id, 'provider' => self::KEY, 'address' => $address, 'sync_cursor' => '0']);
    }

    /**
     * @param  list<string>  $to
     * @param  array<string, mixed>  $envelope
     */
    public function receive(string $from, array $to, string $text = 'Hello', array $envelope = []): string
    {
        $id = 'mail-'.(count($this->emails) + 1);
        $address = fn (string $address): EmailAddress => new EmailAddress($address);

        $this->emails[$id] = new FetchedEmail(new EmailEnvelope(...[
            'id' => $id,
            'threadId' => "thread-{$id}",
            'from' => $address($from),
            'to' => array_map($address, $to),
            'cc' => [],
            'bcc' => [],
            'subject' => 'Question',
            'occurredAt' => CarbonImmutable::now(),
            'messageId' => "<{$id}@example.com>",
            ...$envelope,
        ]), $text, null);

        return $id;
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Fake mail';
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function isConnected(int $userId): bool
    {
        return $this->isConnected;
    }

    public function connectUrl(): string
    {
        return 'https://mail.example/connect';
    }

    public function disconnect(User $actor, int $userId): void
    {
        $this->isConnected = false;
    }

    public function send(int $userId, OutgoingEmail $email): SentEmail
    {
        $failure = array_shift($this->failures['send']);

        if ($failure === null || $this->sendsBeforeFailing) {
            $this->sent[] = $email;
        }

        return $failure === null ? $this->sentEmail(count($this->sent)) : throw $failure;
    }

    public function findSent(int $userId, string $reference, CarbonImmutable $since): ?SentEmail
    {
        foreach ($this->sent as $index => $email) {
            if ($email->reference === $reference) {
                return $this->sentEmail($index + 1);
            }
        }

        return null;
    }

    public function position(int $userId): string
    {
        $this->forgotCursor = false;

        return (string) count($this->emails);
    }

    public function changes(int $userId, string $cursor): ?MailboxChanges
    {
        $failure = array_shift($this->failures['changes']);

        if ($failure !== null) {
            throw $failure;
        }

        return $this->forgotCursor ? null : new MailboxChanges(array_slice(array_keys($this->emails), (int) $cursor), (string) count($this->emails));
    }

    public function since(int $userId, CarbonImmutable $moment, ?string $page = null): MailboxPage
    {
        return new MailboxPage(array_keys(array_filter($this->emails, fn (FetchedEmail $email): bool => $email->envelope->occurredAt->greaterThanOrEqualTo($moment))));
    }

    public function envelope(int $userId, string $id): ?EmailEnvelope
    {
        return $this->emails[$id]->envelope ?? null;
    }

    public function email(int $userId, string $id): ?FetchedEmail
    {
        $this->opened[] = $id;

        return $this->emails[$id] ?? null;
    }

    public function attachment(int $userId, string $id, string $part): ?string
    {
        return null;
    }

    private function sentEmail(int $number): SentEmail
    {
        return new SentEmail("sent-{$number}", "sent-thread-{$number}");
    }
}
