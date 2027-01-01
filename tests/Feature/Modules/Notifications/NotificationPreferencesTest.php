<?php

use App\Models\User;
use App\Modules\Notifications\Contracts\NotificationChannelRegistry;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Models\NotificationPreference;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Modules\Notifications\Fixtures\FakePushChannel;
use Tests\Feature\Modules\Notifications\Fixtures\NotificationTypes;

beforeEach(function () {
    registerFixtureModules();
    NotificationTypes::register();
});

/**
 * The stored choices of a user as `type:channel => enabled`.
 *
 * @return array<string, bool>
 */
function storedChoices(User $user): array
{
    return NotificationPreference::query()
        ->where('user_id', $user->id)
        ->orderBy('type')
        ->orderBy('channel')
        ->get()
        ->mapWithKeys(fn (NotificationPreference $preference): array => ["{$preference->type}:{$preference->channel->value}" => $preference->enabled])
        ->all();
}

it('sends guests to the sign-in page', function (string $method) {
    $this->call($method, '/settings/notifications')->assertRedirect(route('login'));
})->with(['GET', 'PATCH']);

it('shows the types of enabled modules with the user\'s effective choices', function () {
    $user = User::factory()->create();
    NotificationPreference::factory()->for($user)->choice(NotificationTypes::ENTRY_POSTED, NotificationChannel::Mail, false)->create();
    app(NotificationChannelRegistry::class)->register(NotificationChannel::Push, FakePushChannel::class);

    $this->actingAs($user)
        ->withoutVite()
        ->get(route('notifications.preferences.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/notifications', false)
            ->where('groups', [[
                'module' => 'platform',
                'label' => 'Platform',
                'types' => [
                    [
                        'key' => 'platform.export_finished',
                        'label' => 'My export is ready',
                        'description' => 'When a large CSV file you asked for is ready or could not be made.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                            ['channel' => 'push', 'enabled' => false, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'platform.backup_failed',
                        'label' => 'Backup failed',
                        'description' => 'When a backup could not be made or copied off the server.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'platform.import_finished',
                        'label' => 'My import is finished',
                        'description' => 'When a CSV file you imported is finished or had to stop.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                            ['channel' => 'push', 'enabled' => false, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                ],
            ], [
                'module' => 'automation',
                'label' => 'Automation',
                'types' => [
                    [
                        'key' => 'automation.rule_failed',
                        'label' => 'Automation rule failed',
                        'description' => 'When a step of an automation rule fails after its last try.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                ],
            ], [
                'module' => 'integrations',
                'label' => 'Integrations',
                'types' => [
                    [
                        'key' => 'integrations.connection_failed',
                        'label' => 'Connection problem',
                        'description' => 'When a connected service stops working or no longer accepts its keys.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'integrations.webhook_failed',
                        'label' => 'Incoming data not processed',
                        'description' => 'When data sent by a connected service cannot be processed after its last try.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                ],
            ], [
                'module' => 'activities',
                'label' => 'Activities',
                'types' => [
                    [
                        'key' => 'activities.task_assigned',
                        'label' => 'Task assigned to me',
                        'description' => 'When somebody else gives you a task.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => false, 'configurable' => true, 'mandatory' => false, 'available' => true],
                            ['channel' => 'push', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'activities.daily_agenda',
                        'label' => 'Daily agenda',
                        'description' => 'Every business day, your tasks that are due today or overdue.',
                        'inApp' => false,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'activities.missed_call',
                        'label' => 'Missed call',
                        'description' => 'When a customer with an open deal of yours calls the business number and nobody answers.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => false, 'configurable' => true, 'mandatory' => false, 'available' => true],
                            ['channel' => 'push', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                ],
            ], [
                'module' => 'communications',
                'label' => 'Communications',
                'types' => [
                    [
                        'key' => 'communications.mailbox_disconnected',
                        'label' => 'Mailbox disconnected',
                        'description' => 'When the CRM can no longer read and send emails with your mailbox.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'communications.sms_received',
                        'label' => 'SMS from a customer',
                        'description' => 'When a customer of yours sends an SMS to the business number.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                            ['channel' => 'push', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'communications.email_bounced',
                        'label' => 'Email came back',
                        'description' => 'When an email to a customer of yours does not arrive. Needs a connected email service.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                            ['channel' => 'push', 'enabled' => false, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'communications.chat_message',
                        'label' => 'New chat message',
                        'description' => 'When a customer you look after writes in WhatsApp or Messenger, once until the chat is read.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => false, 'configurable' => true, 'mandatory' => false, 'available' => true],
                            ['channel' => 'push', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                ],
            ], [
                'module' => 'pipelines',
                'label' => 'Pipelines',
                'types' => [
                    [
                        'key' => 'pipelines.deal_assigned',
                        'label' => 'Deal assigned to me',
                        'description' => 'When somebody else makes you the owner of a deal.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => false, 'configurable' => true, 'mandatory' => false, 'available' => true],
                            ['channel' => 'push', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'pipelines.deal_won',
                        'label' => 'Deal won',
                        'description' => 'When somebody else wins a deal, for managers of its team and for accounts.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                            ['channel' => 'push', 'enabled' => false, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                ],
            ], [
                'module' => 'leads',
                'label' => 'Leads',
                'types' => [
                    [
                        'key' => 'leads.new_lead_assigned',
                        'label' => 'New lead assigned to me',
                        'description' => 'When a new lead comes in and is given to you.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                            ['channel' => 'push', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'leads.response_escalated',
                        'label' => 'Lead not contacted in time',
                        'description' => 'When nobody contacted a new lead of a team you manage in time.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                            ['channel' => 'push', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'leads.high_score',
                        'label' => 'Lead with a high score',
                        'description' => 'When a lead of a team you manage gets a high score, such as Hot.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                            ['channel' => 'push', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                ],
            ], [
                'module' => 'quotes',
                'label' => 'Quotes',
                'types' => [
                    [
                        'key' => 'quotes.quote_accepted',
                        'label' => 'Quote accepted',
                        'description' => 'When a customer accepts a quote of yours or of a team you manage.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                            ['channel' => 'push', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                ],
            ], [
                'module' => 'scheduling',
                'label' => 'Scheduling',
                'types' => [
                    [
                        'key' => 'scheduling.booking_assigned',
                        'label' => 'Job booked for me',
                        'description' => 'When somebody else books a job for you.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'push', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'scheduling.booking_changed',
                        'label' => 'My job moved or cancelled',
                        'description' => 'When somebody else moves or cancels a job of yours.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'push', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'scheduling.next_day_jobs',
                        'label' => 'My jobs of the next day',
                        'description' => 'Before every working day, the jobs you have on it.',
                        'inApp' => false,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                            ['channel' => 'push', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                ],
            ], [
                'module' => 'billing',
                'label' => 'Billing',
                'types' => [
                    [
                        'key' => 'billing.invoice_review',
                        'label' => 'Invoice to review',
                        'description' => 'When the CRM made an invoice that waits as a draft or could not be sent.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'billing.invoice_paid',
                        'label' => 'Invoice paid',
                        'description' => 'When a payment settles an invoice in full.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'billing.invoice_overdue',
                        'label' => 'Invoice overdue',
                        'description' => 'When an invoice is still unpaid some days after it was due.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => 'billing.overpayment',
                        'label' => 'Too much paid',
                        'description' => 'When more was paid than is due, or a void invoice was paid.',
                        'inApp' => true,
                        'channels' => [],
                    ],
                ],
            ], [
                'module' => 'payments',
                'label' => 'Payments',
                'types' => [
                    [
                        'key' => 'payments.refund_detected',
                        'label' => 'Refund made',
                        'description' => 'When a payment was refunded at the payment provider, or such a refund failed.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                ],
            ], [
                'module' => 'accounting',
                'label' => 'Accounting',
                'types' => [
                    [
                        'key' => 'accounting.sync_problem',
                        'label' => 'Accounting sync problem',
                        'description' => 'When invoices could not be sent to the accounting system, or need something done there.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                ],
            ], [
                'module' => 'reporting',
                'label' => 'Reporting',
                'types' => [
                    [
                        'key' => 'reporting.summary',
                        'label' => 'Report by email',
                        'description' => 'The figures of the last week or month, when an administrator chose you for it.',
                        'inApp' => false,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                ],
            ], [
                'module' => 'ledger',
                'label' => 'Ledger',
                'types' => [
                    [
                        'key' => NotificationTypes::ENTRY_POSTED,
                        'label' => 'Entry posted',
                        'description' => 'When an entry is posted to your ledger.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => false, 'configurable' => true, 'mandatory' => false, 'available' => true],
                            ['channel' => 'push', 'enabled' => false, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                    [
                        'key' => NotificationTypes::SECURITY_NOTICE,
                        'label' => 'Security notice',
                        'description' => 'When something changes that affects your account.',
                        'inApp' => true,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => false, 'mandatory' => true, 'available' => true],
                        ],
                    ],
                    [
                        'key' => NotificationTypes::DAILY_SUMMARY,
                        'label' => 'Daily summary',
                        'description' => 'Every morning.',
                        'inApp' => false,
                        'channels' => [
                            ['channel' => 'mail', 'enabled' => true, 'configurable' => true, 'mandatory' => false, 'available' => true],
                        ],
                    ],
                ],
            ]]));
});

it('stores only the choices that differ from the type defaults', function () {
    $user = User::factory()->create();
    NotificationPreference::factory()->for($user)->choice(NotificationTypes::DAILY_SUMMARY, NotificationChannel::Mail, false)->create();

    $this->actingAs($user)
        ->patch(route('notifications.preferences.update'), ['preferences' => [
            ['type' => NotificationTypes::ENTRY_POSTED, 'channel' => 'mail', 'enabled' => false],
            ['type' => NotificationTypes::ENTRY_POSTED, 'channel' => 'push', 'enabled' => true],
            ['type' => NotificationTypes::DAILY_SUMMARY, 'channel' => 'mail', 'enabled' => true],
        ]])
        ->assertRedirect(route('notifications.preferences.edit'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Notification preferences saved.']);

    expect(storedChoices($user))->toBe([
        NotificationTypes::ENTRY_POSTED.':mail' => false,
        NotificationTypes::ENTRY_POSTED.':push' => true,
    ]);
});

it('changes only the signed-in user\'s choices', function () {
    [$user, $other] = User::factory()->count(2)->create();
    NotificationPreference::factory()->for($other)->choice(NotificationTypes::ENTRY_POSTED, NotificationChannel::Mail, false)->create();

    $this->actingAs($user)->patch(route('notifications.preferences.update'), ['preferences' => [
        ['type' => NotificationTypes::ENTRY_POSTED, 'channel' => 'mail', 'enabled' => true],
    ]])->assertSessionHasNoErrors();

    expect(storedChoices($other))->toBe([NotificationTypes::ENTRY_POSTED.':mail' => false])
        ->and(storedChoices($user))->toBe([]);
});

it('refuses a choice the type does not offer', function (array $choice, string $field, string $message) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('notifications.preferences.edit'))
        ->patch(route('notifications.preferences.update'), ['preferences' => [$choice]])
        ->assertRedirect(route('notifications.preferences.edit'))
        ->assertSessionHasErrors([$field => $message]);

    expect(storedChoices($user))->toBe([]);
})->with([
    'a type that is not registered' => [['type' => 'ledger.unknown', 'channel' => 'mail', 'enabled' => false], 'preferences.0.type', 'The selected preferences.0.type is invalid.'],
    'a type of a disabled module' => [['type' => NotificationTypes::REPORT_READY, 'channel' => 'mail', 'enabled' => false], 'preferences.0.type', 'The selected preferences.0.type is invalid.'],
    'the in-app channel' => [['type' => NotificationTypes::ENTRY_POSTED, 'channel' => 'database', 'enabled' => false], 'preferences.0.channel', 'The selected preferences.0.channel is invalid.'],
    'a mandatory channel' => [['type' => NotificationTypes::SECURITY_NOTICE, 'channel' => 'mail', 'enabled' => false], 'preferences.0.channel', 'This channel cannot be changed for this notification.'],
    'a channel the type does not support' => [['type' => NotificationTypes::DAILY_SUMMARY, 'channel' => 'push', 'enabled' => true], 'preferences.0.channel', 'This channel cannot be changed for this notification.'],
    'no on or off value' => [['type' => NotificationTypes::ENTRY_POSTED, 'channel' => 'mail'], 'preferences.0.enabled', 'The preferences.0.enabled field is required.'],
]);

it('refuses more entries than there are choosable type and channel pairs', function () {
    $user = User::factory()->create();
    $choice = ['type' => NotificationTypes::ENTRY_POSTED, 'channel' => 'mail', 'enabled' => false];

    $this->actingAs($user)
        ->patch(route('notifications.preferences.update'), ['preferences' => array_fill(0, 48, $choice)])
        ->assertSessionHasErrors(['preferences' => 'The preferences field must not have more than 47 items.']);

    expect(storedChoices($user))->toBe([]);
});
