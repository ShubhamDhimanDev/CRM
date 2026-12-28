<?php

use App\Models\User;
use App\Modules\Activities\Models\Activity;
use App\Modules\Contacts\Actions\CreateContact;
use App\Modules\Contacts\Data\ContactData;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Leads\Actions\CaptureLead;
use App\Modules\Leads\Data\LeadData;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;

beforeEach(function () {
    $this->pipeline = Pipeline::factory()->create(['is_default' => true]);
    PipelineStage::factory()->for($this->pipeline)->create();
    $this->contact = app(CreateContact::class)->handle(null, new ContactData(firstName: 'Sam', phone: '+61412345678', locality: 'Perth'));
});

function leadFrom(LeadSource $source, ?User $actor = null, string $email = 'new@example.com'): Activity
{
    $submission = LeadSubmission::factory()->for($source, 'source')->create();
    $data = new ContactData(firstName: 'Alex', email: $email, phone: '+61412345678', locality: 'Sydney');
    $lead = app(CaptureLead::class)->handle($submission, new LeadData(contact: $data, message: 'Please call me'), $actor);

    return Activity::query()->where('context_id', $lead->deal->id)->where('type', CaptureLead::CAPTURED)->sole();
}

test('a form or ad lead shows new details without changing the contact', function (Closure $source) {
    $entry = leadFrom($source());

    expect($this->contact->refresh()->email)->toBeNull()
        ->and($entry->contact_id)->toBe($this->contact->id)
        ->and($entry->body)->toBe("Not on the contact yet, please check:\nEmail: new@example.com\n\nPlease call me");
})->with([
    'form' => fn () => LeadSource::factory()->create(),
    'ad platform' => fn () => LeadSource::factory()->adPlatform()->create(),
]);

test('a lead entered by hand still fills in what the contact lacks', function () {
    $entry = leadFrom(LeadSource::factory()->manual()->create(), User::factory()->create());

    expect($this->contact->refresh()->email)->toBe('new@example.com')
        ->and($this->contact->locality)->toBe('Perth')
        ->and($entry->body)->toBe('Please call me');
});

test('a form that names a new person keeps the message as it is', function () {
    $this->contact->delete();

    expect(leadFrom(LeadSource::factory()->create())->body)->toBe('Please call me')
        ->and(Contact::query()->where('email', 'new@example.com')->exists())->toBeTrue();
});
