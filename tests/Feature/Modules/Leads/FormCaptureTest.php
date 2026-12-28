<?php

use App\Modules\Contacts\Models\Contact;
use App\Modules\Leads\Actions\RotateFormKey;
use App\Modules\Leads\Enums\RejectionReason;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Jobs\ProcessLeadSubmission;
use App\Modules\Leads\Models\ChannelRule;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Leads\Models\ServiceArea;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['locale' => 'en_AU', 'currency' => 'AUD']);
    Pipeline::factory()->default()->withStages()->create();
    $this->source = LeadSource::factory()->create();
    $this->send = fn (array $fields, array $headers = []) => $this->postJson(route('leads.capture.store', $this->source->public_key), $fields, $headers);
});

test('a form post becomes a lead', function () {
    ($this->send)(['name' => 'Ada', 'email' => 'ada@example.com', 'message' => 'Hello'])->assertAccepted()->assertHeader('Access-Control-Allow-Origin', '*');

    $submission = LeadSubmission::query()->sole();
    expect($submission->status)->toBe(SubmissionStatus::Created)
        ->and($submission->deal?->contact->email)->toBe('ada@example.com')
        ->and($submission->deal?->owner_id)->toBeNull();
});

test('a post is kept and only queued, so the visitor does not wait', function () {
    Queue::fake([ProcessLeadSubmission::class]);

    ($this->send)(['email' => 'ada@example.com'])->assertAccepted();

    expect(LeadSubmission::query()->sole()->status)->toBe(SubmissionStatus::Pending);
    Queue::assertPushed(ProcessLeadSubmission::class, 1);
});

test('a refused post makes no deal and is logged with its reason', function (array $options, array $fields, array $headers, int $status, RejectionReason $reason) {
    $this->source->update(['options' => $options]);

    ($this->send)($fields, $headers)->assertStatus($status);

    $submission = LeadSubmission::query()->sole();
    expect($submission->status)->toBe($reason->status())
        ->and($submission->rejection)->toBe($reason->value)
        ->and(Deal::query()->count())->toBe(0)
        ->and(Contact::query()->count())->toBe(0);
})->with([
    'a filled hidden field is not told' => [[], ['email' => 'ada@example.com', 'crm_website_url' => 'x'], [], 202, RejectionReason::Honeypot],
    'no contact details' => [[], ['message' => 'Hello'], [], 422, RejectionReason::NoContactDetails],
    'only a broken email' => [[], ['email' => 'nope'], [], 422, RejectionReason::NoContactDetails],
    'another website' => [['allowed_origins' => ['https://shop.example']], ['email' => 'ada@example.com'], ['Origin' => 'https://evil.example'], 403, RejectionReason::WebsiteNotAllowed],
    'no website named' => [['allowed_origins' => ['https://shop.example']], ['email' => 'ada@example.com'], [], 403, RejectionReason::WebsiteNotAllowed],
]);

test('an allowed website may post, and only it is named in the answer', function () {
    $this->source->update(['options' => ['allowed_origins' => ['https://Shop.example/']]]);

    ($this->send)(['email' => 'ada@example.com'], ['Origin' => 'https://shop.example'])->assertAccepted()->assertHeader('Access-Control-Allow-Origin', 'https://shop.example');
    ($this->send)(['email' => 'ada@example.com'], ['Origin' => 'https://evil.example'])->assertForbidden()->assertHeaderMissing('Access-Control-Allow-Origin');
});

test('a source that is off, archived or gone answers like an unknown form', function (Closure $change) {
    $change($this->source);

    ($this->send)(['email' => 'ada@example.com'])->assertNotFound();
    expect(LeadSubmission::query()->count())->toBe(0);
})->with([
    'off' => [fn (LeadSource $source) => $source->update(['is_active' => false])],
    'archived' => [fn (LeadSource $source) => $source->forceFill(['archived_at' => now()])->save()],
    'with a new key' => [fn (LeadSource $source) => app(RotateFormKey::class)->handle(null, $source)],
]);

test('a post that is too large is refused', function () {
    ($this->send)(['email' => 'ada@example.com', 'message' => str_repeat('a', 70 * 1024)])->assertStatus(413);
});

test('a page form without scripts is sent to the thank-you page', function () {
    $this->source->update(['options' => ['success_url' => 'https://shop.example/thanks']]);

    $this->post(route('leads.capture.store', $this->source->public_key), ['email' => 'ada@example.com'])->assertStatus(303)->assertRedirect('https://shop.example/thanks');
});

test('where the lead came from is read from the page address', function () {
    ChannelRule::factory()->create(['position' => 1]);
    $area = ServiceArea::factory()->withPostcodes(['6000'])->create();
    $this->source->update(['field_map' => ['email' => 'contact.email', 'postcode' => 'contact.postcode']]);

    ($this->send)(['email' => 'ada@example.com', 'postcode' => '6000', 'landing_page' => 'https://shop.example/?utm_medium=cpc&utm_campaign=Spring&gclid=abc'])->assertAccepted();
    ($this->send)(['email' => 'bea@example.com', 'postcode' => '2000'])->assertAccepted();

    [$first, $second] = LeadAttribution::query()->orderBy('id')->get();
    expect($first->channel)->toBe('paid_search')
        ->and($first->utm_campaign)->toBe('Spring')
        ->and($first->click_ids)->toBe(['gclid' => 'abc'])
        ->and($first->service_area_id)->toBe($area->id)
        ->and($first->out_of_area)->toBeFalse()
        ->and($second->out_of_area)->toBeTrue()
        ->and($second->service_area_id)->toBeNull();
});

test('a wrong value for a custom field costs that value and not the lead', function () {
    $good = CustomField::factory()->forEntity(Deal::ALIAS)->text()->create();
    $bad = CustomField::factory()->forEntity(Deal::ALIAS)->number()->create();
    $this->source->update(['field_map' => ['email' => 'contact.email', 'good' => "cf.{$good->key}", 'bad' => "cf.{$bad->key}"]]);

    ($this->send)(['email' => 'ada@example.com', 'good' => 'Oak', 'bad' => 'many'])->assertAccepted();

    $deal = Deal::query()->sole();
    expect($deal->customFields()[$good->key])->toBe('Oak')->and($deal->customFields()[$bad->key] ?? null)->toBeNull();
});
