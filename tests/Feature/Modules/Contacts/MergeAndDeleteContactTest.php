<?php

use App\Modules\Activities\Models\Activity;
use App\Modules\Activities\Models\Task;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Scheduling\Models\Booking;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['locale' => 'en_AU', 'currency' => 'AUD']);
    $this->actingAs(adminUser());
});

test('merging moves the records of a contact and fills what the kept one lacks', function () {
    $kept = Contact::factory()->emailOnly()->create(['email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);
    $merged = Contact::factory()->create(['first_name' => 'Ada', 'last_name' => 'King', 'phone' => '0412345678', 'phone_e164' => '+61412345678']);
    $deal = Deal::factory()->for($merged)->create();
    $task = Task::factory()->about($merged)->create();
    $note = Activity::factory()->on($merged)->create();
    $booking = Booking::factory()->forDeal($deal)->create();
    $message = CustomerMessage::factory()->create(['contact_id' => $merged->id]);

    $this->post(route('contacts.merge', $kept), ['contact' => $merged->id])->assertSessionHasNoErrors()->assertRedirect(route('contacts.show', $kept));

    foreach ([$deal, $task, $note, $booking, $message] as $record) {
        expect($record->refresh()->getAttribute('contact_id'))->toBe($kept->id);
    }

    expect($kept->refresh()->display_name)->toBe('Ada King')
        ->and($kept->email)->toBe('ada@example.com')
        ->and($kept->phone_e164)->toBe('+61412345678')
        ->and(Contact::withTrashed()->findOrFail($merged->id)->merged_into_id)->toBe($kept->id)
        ->and(AuditLog::query()->where('event', 'contacts.contact.merged')->count())->toBe(1);
    $this->get(route('contacts.show', $merged->id))->assertRedirect(route('contacts.show', $kept));
});

test('the user chooses which side a field comes from', function () {
    $kept = Contact::factory()->create();
    $merged = Contact::factory()->create();

    $this->post(route('contacts.merge', $kept), ['contact' => $merged->id, 'fields' => ['email' => 'merged', 'phone' => 'survivor']])->assertSessionHasNoErrors();

    expect($kept->refresh()->email)->toBe($merged->email)
        ->and($kept->email_normalized)->toBe($merged->email_normalized)
        ->and($kept->phone)->not->toBe($merged->phone);
});

test('the address of a contact merged twice leads to the last one', function () {
    [$first, $second, $third] = Contact::factory()->count(3)->create();

    $this->post(route('contacts.merge', $second), ['contact' => $first->id])->assertSessionHasNoErrors();
    $this->post(route('contacts.merge', $third), ['contact' => $second->id])->assertSessionHasNoErrors();

    $this->get(route('contacts.show', $first->id))->assertRedirect(route('contacts.show', $third));
});

test('a contact cannot be merged with itself or a deleted one', function () {
    $contact = Contact::factory()->create();
    $deleted = Contact::factory()->create();
    $deleted->delete();

    $this->post(route('contacts.merge', $contact), ['contact' => $contact->id])->assertSessionHasErrors('contact');
    $this->post(route('contacts.merge', $contact), ['contact' => $deleted->id])->assertSessionHasErrors('contact');
});

test('a contact something still belongs to cannot be deleted', function (Closure $record) {
    $contact = Contact::factory()->create();
    $record($contact);

    $this->from(route('contacts.show', $contact))->delete(route('contacts.destroy', $contact))->assertSessionHasErrors('contact');

    expect($contact->refresh()->trashed())->toBeFalse();
})->with([
    'a deal' => [fn (Contact $contact) => Deal::factory()->for($contact)->create()],
    'a message' => [fn (Contact $contact) => CustomerMessage::factory()->create(['contact_id' => $contact->id])],
]);

test('a contact without records is deleted and its page is gone', function () {
    $contact = Contact::factory()->create();

    $this->delete(route('contacts.destroy', $contact))->assertRedirect(route('contacts.index'));

    $this->assertSoftDeleted($contact);
    $this->get(route('contacts.show', $contact->id))->assertNotFound();
});
