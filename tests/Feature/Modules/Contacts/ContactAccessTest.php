<?php

use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->office = salesOffice();
    $contact = fn (string $owner, string $team): Contact => Contact::factory()
        ->ownedBy($this->office[$owner], $this->office[$team])
        ->create(['email' => "person.{$owner}@example.com", 'email_normalized' => "person.{$owner}@example.com"]);

    $this->contacts = [
        'agent' => $contact('agent', 'sales'),
        'colleague' => $contact('colleague', 'sales'),
        'outsider' => $contact('outsider', 'service'),
    ];
});

test('the list and the pages of contacts show a role only its contacts', function (string $viewer, array $visible) {
    $expected = collect($visible)->map(fn (string $key): int => $this->contacts[$key]->id)->sort()->values()->all();

    $this->actingAs($this->office[$viewer])->get(route('contacts.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('rows.data', fn ($rows): bool => collect($rows)->pluck('id')->sort()->values()->all() === $expected));

    foreach ($this->contacts as $key => $contact) {
        $this->get(route('contacts.show', $contact))->assertStatus(in_array($key, $visible, true) ? 200 : 403);
    }
})->with([
    'an admin sees all' => ['admin', ['agent', 'colleague', 'outsider']],
    'a manager sees the team' => ['manager', ['agent', 'colleague']],
    'an agent sees their own' => ['agent', ['agent']],
    'accounts sees all' => ['accounts', ['agent', 'colleague', 'outsider']],
    'a field technician sees their own' => ['technician', []],
]);

test('the export holds the contacts the user sees, and only for those who may export', function (string $viewer, int $status, array $visible) {
    $response = $this->actingAs($this->office[$viewer])->post(route('contacts.export'))->assertStatus($status);

    if ($status === 200) {
        $csv = $response->streamedContent();

        expect(exportedRows($csv))->toHaveCount(count($visible));

        foreach (array_keys($this->contacts) as $key) {
            expect(str_contains($csv, "person.{$key}@example.com"))->toBe(in_array($key, $visible, true));
        }
    }
})->with([
    'an admin exports all' => ['admin', 200, ['agent', 'colleague', 'outsider']],
    'a manager exports the team' => ['manager', 200, ['agent', 'colleague']],
    'an agent may not export' => ['agent', 403, []],
    'accounts may not export' => ['accounts', 403, []],
    'a field technician may not export' => ['technician', 403, []],
]);

test('nobody changes, deletes or merges a contact outside their access', function (string $user, string $contact) {
    $contact = $this->contacts[$contact];
    $before = $contact->refresh()->getAttributes();

    $this->actingAs($this->office[$user]);
    $this->put(route('contacts.update', $contact), ['first_name' => 'Changed'])->assertForbidden();
    $this->delete(route('contacts.destroy', $contact))->assertForbidden();
    $this->post(route('contacts.merge', $contact), ['contact' => $this->contacts['agent']->id])->assertForbidden();
    $this->withSession(['auth.password_confirmed_at' => now()->unix()])->delete(route('contacts.erase', $contact), ['name' => $contact->display_name])->assertForbidden();

    expect($contact->refresh()->getAttributes())->toEqual($before);
})->with([
    'an agent and a colleague' => ['agent', 'colleague'],
    'a manager and another team' => ['manager', 'outsider'],
    'accounts, who only read' => ['accounts', 'agent'],
]);

test('a manager cannot merge in a contact of another team', function () {
    $this->actingAs($this->office['manager'])
        ->post(route('contacts.merge', $this->contacts['agent']), ['contact' => $this->contacts['outsider']->id])
        ->assertSessionHasErrors('contact');

    expect($this->contacts['outsider']->refresh()->merged_into_id)->toBeNull();
});

test('the contact of a deal a user sees can be opened but not changed', function () {
    $contact = $this->contacts['outsider'];
    Deal::factory()->for($contact)->ownedBy($this->office['agent'], $this->office['sales'])->create();

    $this->actingAs($this->office['agent']);
    $this->get(route('contacts.show', $contact))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.update', false)->where('can.delete', false)->where('can.erase', false));
    $this->put(route('contacts.update', $contact), ['first_name' => 'Changed'])->assertForbidden();
    $this->delete(route('contacts.destroy', $contact))->assertForbidden();
});

test('only roles that create contacts can', function (string $user, bool $mayCreate) {
    $response = $this->actingAs($this->office[$user])->post(route('contacts.store'), ['first_name' => 'Ada', 'email' => 'ada@example.com']);

    $mayCreate ? $response->assertRedirect()->assertSessionHasNoErrors() : $response->assertForbidden();
    expect(Contact::query()->where('email_normalized', 'ada@example.com')->exists())->toBe($mayCreate);
})->with([['admin', true], ['manager', true], ['agent', true], ['accounts', false], ['technician', false]]);

test('a new contact belongs to whoever created it and their team', function () {
    $this->actingAs($this->office['agent'])->post(route('contacts.store'), ['first_name' => 'Ada'])->assertSessionHasNoErrors();

    $contact = Contact::query()->where('display_name', 'Ada')->sole();
    expect($contact->owner_id)->toBe($this->office['agent']->id)
        ->and($contact->team_id)->toBe($this->office['sales']->id);
});
