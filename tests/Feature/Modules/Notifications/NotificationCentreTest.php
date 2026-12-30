<?php

use App\Models\User;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Platform\Enums\DefaultRole;
use Inertia\Testing\AssertableInertia as Assert;

it('sends guests to the sign-in page', function (string $method, string $uri) {
    $this->call($method, $uri)->assertRedirect(route('login'));
})->with([
    'list' => ['GET', '/notifications'],
    'unread count' => ['GET', '/notifications/unread-count'],
    'mark one read' => ['PATCH', '/notifications/9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d/read'],
    'mark all read' => ['PATCH', '/notifications/read-all'],
]);

it('counts only the user\'s own unread notifications', function () {
    $user = User::factory()->create();
    Notification::factory()->forUser($user)->count(2)->create();
    Notification::factory()->forUser($user)->read()->create();
    Notification::factory()->create();

    $this->actingAs($user)
        ->getJson(route('notifications.notifications.unread-count'))
        ->assertOk()
        ->assertExactJson(['count' => 2]);
});

it('shares the unread count with every signed-in page', function () {
    $user = User::factory()->create();
    Notification::factory()->forUser($user)->count(3)->create();
    Notification::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('notifications.unreadCount', 3));
});

it('lists the user\'s own notifications newest first', function () {
    $user = User::factory()->create();
    $older = Notification::factory()->forUser($user)->read()->create(['created_at' => now()->subDay()]);
    $newer = Notification::factory()->forUser($user)->create();
    Notification::factory()->create();

    $this->actingAs($user)
        ->withoutVite()
        ->get(route('notifications.notifications.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('notifications/index', false)
            ->where('unreadCount', 1)
            ->has('notifications.data', 2)
            ->where('notifications.data.0.id', $newer->id)
            ->where('notifications.data.0.title', $newer->data['title'])
            ->where('notifications.data.0.url', '/dashboard')
            ->where('notifications.data.0.readAt', null)
            ->where('notifications.data.1.id', $older->id)
            ->whereType('notifications.data.1.readAt', 'string'));
});

it('marks one of the user\'s notifications read', function () {
    $user = User::factory()->create();
    $notification = Notification::factory()->forUser($user)->create();
    $other = Notification::factory()->forUser($user)->create();

    $this->actingAs($user)
        ->from(route('notifications.notifications.index'))
        ->patch(route('notifications.notifications.read', $notification->id))
        ->assertRedirect(route('notifications.notifications.index'));

    expect($notification->fresh()->read_at)->not->toBeNull()
        ->and($other->fresh()->read_at)->toBeNull();
});

it('answers a JSON mark-read request with no content', function () {
    $user = User::factory()->create();
    $notification = Notification::factory()->forUser($user)->create();

    $this->actingAs($user)
        ->patchJson(route('notifications.notifications.read', $notification->id))
        ->assertNoContent();

    expect($notification->fresh()->read_at)->not->toBeNull();
});

it('hides another user\'s notification from everyone, the Owner included', function (Closure $actor) {
    $notification = Notification::factory()->create();

    $this->actingAs($actor())
        ->patch(route('notifications.notifications.read', $notification->id))
        ->assertNotFound();

    expect($notification->fresh()->read_at)->toBeNull();
})->with([
    'another user' => fn (): User => User::factory()->create(),
    'the Owner' => fn (): User => userWithRole(DefaultRole::Owner),
]);

it('marks all of the user\'s notifications read and no one else\'s', function () {
    $user = User::factory()->create();
    Notification::factory()->forUser($user)->count(2)->create();
    $someoneElses = Notification::factory()->create();

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->patch(route('notifications.notifications.read-all'))
        ->assertRedirect(route('dashboard'));

    expect(Notification::query()->ownedBy($user)->whereNull('read_at')->count())->toBe(0)
        ->and($someoneElses->fresh()->read_at)->toBeNull();
});

it('leads on to the older notifications', function () {
    $user = User::factory()->create();
    Notification::factory()->forUser($user)->count(21)->create();

    $older = $this->actingAs($user)->get(route('notifications.notifications.index'))->assertOk()->inertiaProps('notifications.next_page_url');

    $this->get($older)->assertInertia(fn (Assert $page) => $page->has('notifications.data', 1));
});
