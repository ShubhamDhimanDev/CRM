<?php

use App\Models\User;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\PaymentTermsSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Events\SettingsUpdated;
use App\Modules\Platform\Listeners\SendBankDetailsChangedAlert;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\Notifications\BankDetailsChanged;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mailer\Transport\TransportException;

/**
 * @param  list<array{label: string, value: string}>  $bankDetails
 */
function saveBankDetails(?User $actor, array $bankDetails): void
{
    app(UpdateSettings::class)->handle($actor, PaymentTermsSettings::class, ['bank_details' => $bankDetails]);
}

beforeEach(function () {
    Setting::factory()->forGroup(BrandSettings::class, ['display_name' => 'Northwind Services'])->create();
    Setting::factory()->forGroup(RegionalSettings::class, ['timezone' => 'Australia/Sydney', 'date_format' => 'DD/MM/YYYY'])->create();
    Setting::factory()->forGroup(PaymentTermsSettings::class, ['bank_details' => [
        ['label' => 'Account name', 'value' => 'Northwind Services'],
        ['label' => 'Account number', 'value' => '11112222'],
        ['label' => 'Branch', 'value' => '062'],
    ]])->create();
});

it('emails every active Owner with masked values when the bank details change', function () {
    Notification::fake();
    $owner = userWithRole(DefaultRole::Owner);
    $otherOwner = userWithRole(DefaultRole::Owner);
    $formerOwner = userWithRole(DefaultRole::Owner);
    $formerOwner->forceFill(['deactivated_at' => now()])->save();
    $accounts = userWithRole(DefaultRole::Accounts);
    $accounts->forceFill(['name' => 'Priya Shah', 'email' => 'priya@example.test'])->save();
    $this->travelTo('2026-12-14 01:30:00');

    saveBankDetails($accounts, [
        ['label' => 'Account name', 'value' => 'Northwind Services'],
        ['label' => 'Account number', 'value' => '99998888'],
        ['label' => 'SWIFT', 'value' => 'NWSVAU2S'],
    ]);

    $auditLog = AuditLog::query()->sole();
    Notification::assertSentTo([$owner, $otherOwner], BankDetailsChanged::class, function (BankDetailsChanged $notification, array $channels, User $notifiable) use ($auditLog): bool {
        $mail = $notification->toMail($notifiable);

        return $channels === ['mail']
            && $mail->subject === 'Bank details changed - Northwind Services'
            && $notification->changedBy === 'Priya Shah (priya@example.test)'
            && $notification->changedAt === '14/12/2026 12:30 (Australia/Sydney)'
            && $notification->changes === [
                'Changed Account number: …2222 to …8888',
                'Added SWIFT: …AU2S',
                'Removed Branch: …',
            ]
            && $mail->actionUrl === url('/admin/platform/settings/payment-terms')
            && $notification->auditUrl === url('/admin/platform/audit-log/'.$auditLog->id)
            && in_array('If you did not expect this change, check the bank details before any invoice is sent.', $mail->outroLines, true);
    });
    Notification::assertNotSentTo([$formerOwner, $accounts], BankDetailsChanged::class);
});

it('names the system when an upgrade or pack changes the bank details', function () {
    Notification::fake();
    $owner = userWithRole(DefaultRole::Owner);

    saveBankDetails(null, [['label' => 'Account number', 'value' => '99998888']]);

    Notification::assertSentTo($owner, BankDetailsChanged::class, fn (BankDetailsChanged $notification): bool => $notification->changedBy === 'System (upgrade or pack)');
});

it('escapes Markdown in labels so a label cannot add a link to the mail', function () {
    Notification::fake();
    $owner = userWithRole(DefaultRole::Owner);

    saveBankDetails(null, [['label' => '[Verify here](https://evil.example)', 'value' => '1234']]);

    Notification::assertSentTo($owner, BankDetailsChanged::class, fn (BankDetailsChanged $notification): bool => in_array('Added \[Verify here\](https://evil.example): …', $notification->changes, true));
});

it('sends nothing when other payment terms change', function () {
    Notification::fake();
    userWithRole(DefaultRole::Owner);

    app(UpdateSettings::class)->handle(null, PaymentTermsSettings::class, ['due_days' => 30]);

    Notification::assertNothingSent();
});

it('logs a warning and sends nothing when there is no active Owner', function () {
    Notification::fake();
    Log::spy();

    saveBankDetails(null, [['label' => 'Account number', 'value' => '99998888']]);

    Notification::assertNothingSent();
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message): bool => str_contains($message, 'no active Owner'));
});

it('queues the alert on the notifications queue with ids only', function () {
    Queue::fake();
    $owner = userWithRole(DefaultRole::Owner);

    saveBankDetails($owner, [['label' => 'Account number', 'value' => '99998888']]);

    Queue::assertPushedOn('notifications', CallQueuedListener::class, function (CallQueuedListener $job) use ($owner): bool {
        $event = $job->data[0];

        return $job->class === SendBankDetailsChangedAlert::class
            && $job->tries === 3
            && $job->backoff === [60, 300]
            && $event->actorId === $owner->id
            && $event->auditLogId === AuditLog::query()->sole()->id
            && ! str_contains(serialize($job), '99998888')
            && ! str_contains(serialize($job), '11112222');
    });
});

it('keeps the save when the mail transport fails on the worker', function () {
    config(['queue.default' => 'database']);
    Mail::extend('failing', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('SMTP server unavailable.');
        }

        public function __toString(): string
        {
            return 'failing://';
        }
    });
    config(['mail.mailers.failing' => ['transport' => 'failing'], 'mail.default' => 'failing']);
    userWithRole(DefaultRole::Owner);

    saveBankDetails(null, [['label' => 'Account number', 'value' => '99998888']]);
    $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'notifications', '--once' => true])->assertSuccessful();

    expect(Setting::query()->where('group', 'platform.payment_terms')->sole()->payload['bank_details'])
        ->toBe([['label' => 'Account number', 'value' => '99998888']])
        ->and(AuditLog::query()->count())->toBe(1)
        ->and(DB::table('jobs')->where('queue', 'notifications')->value('attempts'))->toBe(1);
});

it('reports every entry of a label that was saved more than once before labels had to be distinct', function () {
    Notification::fake();
    $owner = userWithRole(DefaultRole::Owner);
    $auditLog = AuditLog::factory()->create([
        'event' => 'platform.setting.updated',
        'diff' => [
            'before' => ['bank_details' => [['label' => 'Account', 'value' => '11112222'], ['label' => 'Account', 'value' => '33334444']]],
            'after' => ['bank_details' => [['label' => 'Account', 'value' => '11112222'], ['label' => 'Account', 'value' => '55556666'], ['label' => 'account', 'value' => '77778888'], ['label' => 'IBAN', 'value' => 'GB00 9999']]],
        ],
    ]);

    app(SendBankDetailsChangedAlert::class)->handle(new SettingsUpdated('platform.payment_terms', ['bank_details'], null, $auditLog->id));

    Notification::assertSentTo($owner, BankDetailsChanged::class, fn (BankDetailsChanged $notification): bool => $notification->changes === [
        'Changed Account: …4444 to …6666',
        'Added account: …8888',
        'Added IBAN: …9999',
    ]);
});

it('reports a removed entry and a renamed label as removed and added', function () {
    Notification::fake();
    $owner = userWithRole(DefaultRole::Owner);

    saveBankDetails(null, [
        ['label' => 'Account title', 'value' => 'Northwind Services'],
        ['label' => 'Account number', 'value' => '11112222'],
    ]);

    Notification::assertSentTo($owner, BankDetailsChanged::class, fn (BankDetailsChanged $notification): bool => $notification->changes === [
        'Added Account title: …ices',
        'Removed Account name: …ices',
        'Removed Branch: …',
    ]);
});
