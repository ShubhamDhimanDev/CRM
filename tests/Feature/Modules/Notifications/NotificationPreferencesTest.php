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
        ->patch(route('notifications.preferences.update'), ['preferences' => array_fill(0, 7, $choice)])
        ->assertSessionHasErrors(['preferences' => 'The preferences field must not have more than 6 items.']);

    expect(storedChoices($user))->toBe([]);
});
