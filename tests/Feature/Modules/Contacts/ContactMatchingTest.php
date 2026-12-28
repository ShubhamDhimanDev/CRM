<?php

use App\Models\User;
use App\Modules\Contacts\Actions\FindOrCreateContact;
use App\Modules\Contacts\Data\ContactData;
use App\Modules\Contacts\Events\ContactUpdated;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['locale' => 'en_AU', 'currency' => 'AUD']);
    $this->match = fn (string $first = '', ?string $email = null, ?string $phone = null, ?string $last = null, ?string $country = null): Contact => app(FindOrCreateContact::class)
        ->handle(null, new ContactData(firstName: $first, lastName: $last, email: $email, phone: $phone, countryCode: $country));
});

test('an email is matched whatever its capitals and spaces', function () {
    $contact = Contact::factory()->create(['email' => 'Ada@Example.com', 'email_normalized' => 'ada@example.com']);

    expect(($this->match)('Someone', ' ADA@example.COM ')->id)->toBe($contact->id)
        ->and(Contact::query()->count())->toBe(1);
});

test('emails that differ only by an accent are different people', function (string $known, string $written) {
    $contact = Contact::factory()->create(['email' => $known, 'email_normalized' => $known, 'phone' => null, 'phone_e164' => null]);

    $found = ($this->match)('Other', $written);

    expect($found->id)->not->toBe($contact->id)
        ->and($found->email_normalized)->toBe($written);
})->with([['jose@example.com', 'josé@example.com'], ['muller@example.com', 'müller@example.com']]);

test('a phone number is matched however it is written', function (string $written) {
    $contact = Contact::factory()->create(['phone' => '0412 345 678', 'phone_e164' => '+61412345678']);

    expect(($this->match)(phone: $written)->id)->toBe($contact->id);
})->with(['0412345678', '+61 412 345 678', '(04) 1234 5678', '0011 61 412 345 678']);

test('the country of the address decides what a local number means', function () {
    Contact::factory()->create(['phone' => '0412 345 678', 'phone_e164' => '+61412345678']);

    $found = ($this->match)('Bea', phone: '07400 123456', country: 'gb');

    expect($found->phone_e164)->toBe('+447400123456')
        ->and(Contact::query()->count())->toBe(2);
});

test('text that is no phone number is kept but matches nobody', function () {
    $first = ($this->match)('Ada', phone: 'call me');
    $second = ($this->match)('Bea', phone: 'call me');

    expect($first->phone)->toBe('call me')
        ->and($first->phone_e164)->toBeNull()
        ->and($second->id)->not->toBe($first->id);
});

test('an email match wins over a phone match', function () {
    $byEmail = Contact::factory()->create(['email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);
    Contact::factory()->create(['phone' => '0412345678', 'phone_e164' => '+61412345678']);

    expect(($this->match)(email: 'ada@example.com', phone: '0412345678')->id)->toBe($byEmail->id);
});

test('a match fills what was empty and overwrites nothing', function () {
    Event::fake([ContactUpdated::class]);
    $contact = Contact::factory()->phoneOnly()->create(['phone' => '0412345678', 'phone_e164' => '+61412345678', 'locality' => 'Perth']);

    $found = app(FindOrCreateContact::class)->handle(null, new ContactData(firstName: 'Ada', email: 'ada@example.com', phone: '+61412345678', locality: 'Sydney'));

    expect($found->id)->toBe($contact->id)
        ->and($found->display_name)->toBe('Ada')
        ->and($found->email_normalized)->toBe('ada@example.com')
        ->and($found->phone)->toBe('0412345678')
        ->and($found->locality)->toBe('Perth');
    Event::assertDispatchedTimes(ContactUpdated::class, 1);
});

test('a match without anything new changes nothing', function () {
    Event::fake([ContactUpdated::class]);
    Contact::factory()->create(['email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);

    ($this->match)('Someone', 'ada@example.com');

    Event::assertNotDispatched(ContactUpdated::class);
});

test('the oldest of several matches is used', function () {
    $oldest = Contact::factory()->create(['email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);
    Contact::factory()->create(['email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);

    expect(($this->match)(email: 'ada@example.com')->id)->toBe($oldest->id);
});

test('merged, deleted and erased contacts are not matched', function (array $state) {
    $gone = Contact::factory()->create(['email' => 'ada@example.com', 'email_normalized' => 'ada@example.com', ...$state]);

    expect(($this->match)('Ada', 'ada@example.com')->id)->not->toBe($gone->id);
})->with([
    'merged' => [fn (): array => ['merged_into_id' => Contact::factory()->create()->id, 'deleted_at' => now()]],
    'deleted' => [fn (): array => ['deleted_at' => now()]],
    'erased' => [fn (): array => ['erased_at' => now()]],
]);

test('a new contact is named by its name, else its email, else its phone', function (array $data, string $name) {
    expect(app(FindOrCreateContact::class)->handle(null, new ContactData(...$data))->display_name)->toBe($name);
})->with([
    [['firstName' => 'Ada', 'lastName' => 'King', 'email' => 'ada@example.com'], 'Ada King'],
    [['email' => 'ada@example.com', 'phone' => '0412345678'], 'ada@example.com'],
    [['phone' => '0412345678'], '0412345678'],
]);

test('a new contact is given the owner and their team', function () {
    $office = salesOffice();
    $contact = app(FindOrCreateContact::class)->handle(null, new ContactData(firstName: 'Ada'), $office['agent']);

    expect($contact->owner_id)->toBe($office['agent']->id)->and($contact->team_id)->toBe($office['sales']->id);
});

test('a contact needs a name, an email or a phone number', function () {
    $this->actingAs(adminUser())->post(route('contacts.store'), ['locality' => 'Perth'])->assertSessionHasErrors('first_name');

    expect(Contact::query()->count())->toBe(0);
});

test('an invalid email is refused', function () {
    $this->actingAs(adminUser())->post(route('contacts.store'), ['first_name' => 'Ada', 'email' => 'not-an-email'])->assertSessionHasErrors('email');
});

test('editing a contact works out its name, email and number again', function () {
    $contact = Contact::factory()->create();

    $this->actingAs(adminUser())->put(route('contacts.update', $contact), ['first_name' => 'Ada', 'last_name' => 'King', 'email' => 'Ada@Example.com', 'phone' => '0412 345 678'])
        ->assertSessionHasNoErrors()->assertRedirect(route('contacts.show', $contact));

    expect($contact->refresh()->only(['display_name', 'email', 'email_normalized', 'phone_e164']))->toBe([
        'display_name' => 'Ada King',
        'email' => 'Ada@Example.com',
        'email_normalized' => 'ada@example.com',
        'phone_e164' => '+61412345678',
    ]);
});

test('the possible duplicates of a contact leave out those the user may not see', function () {
    $office = salesOffice();
    $email = ['email' => 'ada@example.com', 'email_normalized' => 'ada@example.com'];
    $contact = Contact::factory()->ownedBy($office['agent'], $office['sales'])->create($email);
    $mine = Contact::factory()->ownedBy($office['agent'], $office['sales'])->create($email);
    Contact::factory()->ownedBy($office['outsider'], $office['service'])->create($email);

    $shown = fn (User $user): array => $this->actingAs($user)->get(route('contacts.show', $contact))->assertOk()->inertiaProps('duplicates');

    expect(array_column($shown($office['agent']), 'id'))->toBe([$mine->id])
        ->and($shown($office['agent'])[0]['canMerge'])->toBeFalse()
        ->and($shown($office['admin']))->toHaveCount(2)
        ->and($shown($office['admin'])[0]['canMerge'])->toBeTrue();
});

test('an email with an accent makes no duplicate of the one without', function () {
    $contact = Contact::factory()->create(['email' => 'jose@example.com', 'email_normalized' => 'jose@example.com']);
    Contact::factory()->create(['email' => 'josé@example.com', 'email_normalized' => 'josé@example.com']);

    expect($this->actingAs(adminUser())->get(route('contacts.show', $contact))->inertiaProps('duplicates'))->toBe([]);
});
