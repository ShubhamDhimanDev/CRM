<?php

use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use Tests\Feature\Modules\Notifications\Fixtures\NotificationTypes;

it('lists only the types of enabled modules as active', function () {
    registerFixtureModules();
    $types = NotificationTypes::register();

    expect(array_keys($types->active()))->toBe([
        'platform.export_finished',
        'platform.backup_failed',
        'platform.import_finished',
        'automation.rule_failed',
        'integrations.connection_failed',
        'integrations.webhook_failed',
        'activities.task_assigned',
        'activities.daily_agenda',
        'activities.missed_call',
        'communications.mailbox_disconnected',
        'communications.sms_received',
        'communications.email_bounced',
        'communications.chat_message',
        'pipelines.deal_assigned',
        'pipelines.deal_won',
        'leads.new_lead_assigned',
        'leads.response_escalated',
        'leads.high_score',
        'quotes.quote_accepted',
        'scheduling.booking_assigned',
        'scheduling.booking_changed',
        'scheduling.next_day_jobs',
        'billing.invoice_review',
        'billing.invoice_paid',
        'billing.invoice_overdue',
        'billing.overpayment',
        'payments.refund_detected',
        'accounting.sync_problem',
        'reporting.summary',
        NotificationTypes::ENTRY_POSTED,
        NotificationTypes::SECURITY_NOTICE,
        NotificationTypes::DAILY_SUMMARY,
    ])
        ->and($types->isActive(NotificationTypes::REPORT_READY))->toBeFalse()
        ->and($types->has(NotificationTypes::REPORT_READY))->toBeTrue();
});

it('refuses an invalid type declaration', function (NotificationType $type, string $message) {
    expect(fn () => app(NotificationTypeRegistry::class)->register($type))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'key without a module' => [new NotificationType('entry_posted', 'Entry', 'Entry.', [NotificationChannel::Database]), 'must be named'],
    'key with capitals' => [new NotificationType('ledger.EntryPosted', 'Entry', 'Entry.', [NotificationChannel::Database]), 'must be named'],
    'no channel' => [new NotificationType('ledger.entry_posted', 'Entry', 'Entry.', []), 'at least one channel'],
    'a default the type does not support' => [new NotificationType('ledger.entry_posted', 'Entry', 'Entry.', [NotificationChannel::Database], defaults: [NotificationChannel::Mail]), 'does not support'],
    'the in-app channel as mandatory' => [new NotificationType('ledger.entry_posted', 'Entry', 'Entry.', [NotificationChannel::Database], mandatory: [NotificationChannel::Database]), 'always on'],
    'a channel listed twice' => [new NotificationType('ledger.entry_posted', 'Entry', 'Entry.', [NotificationChannel::Mail, NotificationChannel::Mail]), 'more than once'],
]);

it('refuses a type key that is already registered', function () {
    $type = new NotificationType('ledger.entry_posted', 'Entry', 'Entry.', [NotificationChannel::Database]);
    $types = app(NotificationTypeRegistry::class);
    $types->register($type);

    $types->register($type);
})->throws(InvalidArgumentException::class, 'Notification type [ledger.entry_posted] is already registered.');
