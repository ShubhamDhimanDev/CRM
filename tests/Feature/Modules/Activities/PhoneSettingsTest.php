<?php

use App\Modules\Activities\Data\Settings\PhoneSettings;
use App\Modules\Activities\Models\PhoneCall;
use App\Modules\Contacts\Actions\EraseContact;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Enums\DefaultRole;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->admin = staffMember(DefaultRole::Admin);
    $this->section = ['module' => 'activities', 'section' => 'phone'];
});

test('an admin says who answers calls', function () {
    $this->actingAs($this->admin)->get(route('admin.settings.edit', $this->section))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('activities/admin/settings/phone')->where('values.ring_seconds', 20));

    $this->put(route('admin.settings.update', $this->section), ['forward_to' => ['+61400000001'], 'ring_seconds' => 15, 'missed_message' => 'We call back.'])->assertSessionHasNoErrors();

    expect(app(Settings::class)->get(PhoneSettings::class))->forward_to->toBe(['+61400000001'])->ring_seconds->toBe(15);
});

test('wrong phone settings are refused', function (array $change, string $field) {
    $this->actingAs($this->admin)
        ->put(route('admin.settings.update', $this->section), [...PhoneSettings::defaults(), ...$change])
        ->assertSessionHasErrors($field);
})->with([
    'a local number' => [['forward_to' => ['0400 000 001']], 'forward_to.0'],
    'the same number twice' => [['forward_to' => ['+61400000001', '+61400000001']], 'forward_to.0'],
    'too many phones' => [['forward_to' => array_map(fn (int $number): string => "+6140000000{$number}", range(1, 6))], 'forward_to'],
    'too short to answer' => [['ring_seconds' => 4], 'ring_seconds'],
    'nothing to say' => [['missed_message' => ''], 'missed_message'],
]);

test('the timeline offers the call button only when a call can start', function (bool $isConnected, ?string $phone, ?string $state) {
    if ($isConnected) {
        IntegrationConnection::factory()->forProvider('twilio')->withCredentials(['auth_token' => 'token-1'])
            ->create(['settings' => ['account_sid' => 'AC'.str_repeat('a', 32), 'phone_number' => '+61380000000']]);
    }

    $this->admin->update(['phone' => $phone]);
    $contact = Contact::factory()->create(['phone' => '0412 345 678', 'phone_e164' => '+61412345678']);

    $this->actingAs($this->admin)->getJson(route('activities.timeline.index', ['target' => Contact::ALIAS, 'id' => $contact->id]))
        ->assertOk()->assertJsonPath('clickToCall', $state);
})->with([
    'no service' => [false, '+61400000009', null],
    'no own phone' => [true, null, 'no_own_phone'],
    'ready' => [true, '+61400000009', 'ready'],
]);

test('call records go with an erased customer and after 90 days', function () {
    $contact = Contact::factory()->create();
    PhoneCall::factory()->create(['contact_id' => $contact->id]);
    PhoneCall::factory()->create(['started_at' => now()->subDays(91), 'created_at' => now()->subDays(91)]);
    $recent = PhoneCall::factory()->create();

    app(EraseContact::class)->handle($this->admin, $contact);
    $this->artisan('model:prune', ['--model' => [PhoneCall::class]])->assertSuccessful();

    expect(PhoneCall::query()->pluck('id')->all())->toBe([$recent->id]);
});
