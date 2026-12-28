<?php

use App\Modules\Activities\Models\Activity;
use App\Modules\Contacts\Data\ContactData;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Leads\Actions\CaptureLead;
use App\Modules\Leads\Data\CapturedLead;
use App\Modules\Leads\Data\LeadData;
use App\Modules\Leads\Data\Settings\LeadCaptureSettings;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Events\LeadCaptured;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['locale' => 'en_AU', 'currency' => 'AUD']);
    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
    $this->source = LeadSource::factory()->create();
    $this->capture = fn (array $contact, ?string $externalId = null, array $lead = []): CapturedLead => app(CaptureLead::class)->handle(
        new LeadSubmission(['source_id' => $this->source->id, 'external_id' => $externalId, 'status' => SubmissionStatus::Pending, 'payload' => $contact, 'received_at' => now()]),
        new LeadData(...['contact' => new ContactData(...$contact), ...$lead]),
    );
});

test('a lead becomes a contact with a deal in the default pipeline', function () {
    Event::fake([LeadCaptured::class]);

    $captured = ($this->capture)(['firstName' => 'Ada', 'phone' => '0412 345 678'], lead: ['message' => 'Please call']);

    expect($captured->isNewDeal)->toBeTrue()
        ->and($captured->deal->title)->toBe('Ada')
        ->and($captured->deal->pipeline_id)->toBe($this->pipeline->id)
        ->and($captured->deal->contact->phone_e164)->toBe('+61412345678')
        ->and($captured->deal->contact->email)->toBeNull()
        ->and($captured->submission->status)->toBe(SubmissionStatus::Created)
        ->and($captured->submission->deal_id)->toBe($captured->deal->id)
        ->and(LeadAttribution::query()->where('deal_id', $captured->deal->id)->sole()->source_id)->toBe($this->source->id)
        ->and(Activity::query()->where('type', CaptureLead::CAPTURED)->sole()->body)->toBe('Please call');
    Event::assertDispatchedTimes(LeadCaptured::class, 1);
});

test('a second enquiry within the window joins the open deal, a later one does not', function () {
    $this->freezeSecond();
    $first = ($this->capture)(['firstName' => 'Ada', 'phone' => '0412345678']);

    $this->travel(24)->hours();
    $second = ($this->capture)(['phone' => '+61 412 345 678'], lead: ['value' => '80']);
    $this->travel(1)->seconds();
    $third = ($this->capture)(['phone' => '0412345678']);

    expect($second->isNewDeal)->toBeFalse()
        ->and($second->deal->id)->toBe($first->deal->id)
        ->and($second->deal->value?->storageValue())->toBe('80.0000')
        ->and($second->submission->status)->toBe(SubmissionStatus::Attached)
        ->and($third->isNewDeal)->toBeTrue()
        ->and($third->deal->contact_id)->toBe($first->deal->contact_id)
        ->and(LeadAttribution::query()->count())->toBe(2);
});

test('the window can be changed and switched off', function (int $hours, bool $joins) {
    storeSettings(LeadCaptureSettings::class, ['dedupe_window_hours' => $hours]);
    $first = ($this->capture)(['email' => 'ada@example.com']);
    $this->travel(47)->hours();

    expect(($this->capture)(['email' => 'ada@example.com'])->deal->id === $first->deal->id)->toBe($joins);
})->with([[48, true], [0, false]]);

test('an enquiry joins no closed deal and no deal of another pipeline', function (Closure $deal) {
    $contact = Contact::factory()->create(['email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);
    $deal->call($this, $contact);

    expect(($this->capture)(['email' => 'ada@example.com'])->isNewDeal)->toBeTrue();
})->with([
    'lost' => [fn (Contact $contact) => Deal::factory()->for($this->pipeline)->for($contact)->lost()->create()],
    'won' => [fn (Contact $contact) => Deal::factory()->for($this->pipeline)->for($contact)->won()->create()],
    'another pipeline' => [fn (Contact $contact) => Deal::factory()->for(Pipeline::factory()->withStages())->for($contact)->create()],
]);

test('the same outside id of a source is one lead, that of another source its own', function () {
    Event::fake([LeadCaptured::class]);
    $first = ($this->capture)(['email' => 'ada@example.com'], '77');
    $again = ($this->capture)(['email' => 'ada@example.com'], '77');

    expect($again->isNewDeal)->toBeFalse()
        ->and($again->submission->id)->toBe($first->submission->id)
        ->and(LeadSubmission::query()->count())->toBe(1)
        ->and(Activity::query()->where('type', CaptureLead::RESUBMITTED)->count())->toBe(0);
    Event::assertDispatchedTimes(LeadCaptured::class, 1);

    $this->source = LeadSource::factory()->create();
    ($this->capture)(['email' => 'ada@example.com'], '77');
    expect(LeadSubmission::query()->count())->toBe(2);
});

test('when the email and the phone belong to different contacts the email wins and the timeline says so once', function () {
    $byEmail = Contact::factory()->create(['email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);
    $byPhone = Contact::factory()->create(['phone' => '0412345678', 'phone_e164' => '+61412345678']);

    $first = ($this->capture)(['email' => 'ada@example.com', 'phone' => '0412345678']);
    ($this->capture)(['email' => 'ada@example.com', 'phone' => '0412345678']);

    $entry = Activity::query()->where('type', 'contacts.possible_duplicate')->sole();
    expect($first->deal->contact_id)->toBe($byEmail->id)
        ->and($entry->contact_id)->toBe($byEmail->id)
        ->and($entry->properties['duplicate_contact_id'])->toBe($byPhone->id)
        ->and($byEmail->refresh()->phone)->not->toBe('0412345678');
});

test('a source with its own pipeline uses it until it is archived', function () {
    $own = Pipeline::factory()->withStages()->create();
    $this->source->update(['pipeline_id' => $own->id]);

    expect(($this->capture)(['email' => 'ada@example.com'])->deal->pipeline_id)->toBe($own->id);

    $own->forceFill(['archived_at' => now()])->save();
    $this->source = $this->source->fresh();
    expect(($this->capture)(['email' => 'bea@example.com'])->deal->pipeline_id)->toBe($this->pipeline->id);
});

test('a contact is not matched to one of the same email with an accent', function () {
    Contact::factory()->create(['email' => 'jose@example.com', 'email_normalized' => 'jose@example.com']);

    expect(($this->capture)(['email' => 'josé@example.com'])->deal->contact->email)->toBe('josé@example.com');
});

test('the default tags of the source are put on the deal', function () {
    $this->source->update(['options' => ['default_tags' => ['Web']]]);
    $this->source = $this->source->fresh();

    expect(($this->capture)(['email' => 'ada@example.com'], lead: ['tags' => ['Fence']])->deal->tags()->orderBy('name')->pluck('name')->all())->toBe(['Fence', 'Web']);
});
