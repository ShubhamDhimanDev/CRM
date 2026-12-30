<?php

use App\Modules\Activities\Models\Activity;
use App\Modules\Communications\Actions\AllowMarketing;
use App\Modules\Communications\Actions\OptOutOfMarketing;
use App\Modules\Communications\Actions\RecordMarketingConsent;
use App\Modules\Communications\Enums\ConsentSource;
use App\Modules\Communications\Models\ConsentRecord;
use App\Modules\Communications\Models\MarketingOptOut;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Contacts\Actions\EraseContact;
use App\Modules\Contacts\Actions\MergeContacts;
use App\Modules\Contacts\Data\MergeChoices;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Leads\Data\FieldTargets;
use App\Modules\Leads\Data\FormOptions;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\ImportRun;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['locale' => 'en_AU', 'currency' => 'AUD']);
    $this->contact = Contact::factory()->create(['first_name' => 'Ada', 'email' => 'Ada@example.com', 'email_normalized' => 'ada@example.com']);
    $this->admin = staffMember(DefaultRole::Admin);
    $this->agreed = fn (?Contact $contact = null): bool => app(MarketingConsent::class)
        ->constrain(Contact::query()->whereKey(($contact ?? $this->contact)->id))->exists();
});

test('a user notes and removes a consent, with how it was given', function () {
    $this->actingAs($this->admin)
        ->post(route('communications.contacts.consent.store', $this->contact), ['wording' => 'Asked on the phone'])
        ->assertSessionHasNoErrors();

    expect(($this->agreed)())->toBeTrue()
        ->and(ConsentRecord::query()->sole())->wording->toBe('Asked on the phone')->source->toBe(ConsentSource::Staff)->created_by->toBe($this->admin->id)->email->toBe('ada@example.com')
        ->and(Activity::query()->where('type', RecordMarketingConsent::AGREED)->count())->toBe(1);

    $this->delete(route('communications.contacts.consent.destroy', $this->contact))->assertSessionHasNoErrors();

    expect(($this->agreed)())->toBeFalse()->and(ConsentRecord::query()->sole()->withdrawn_at)->not->toBeNull();
});

test('a consent needs an explanation, an address and a customer who did not unsubscribe', function (Closure $prepare, string $wording) {
    $prepare->call($this);

    $this->actingAs($this->admin)
        ->post(route('communications.contacts.consent.store', $this->contact), ['wording' => $wording])
        ->assertSessionHasErrors('wording');

    expect(ConsentRecord::query()->count())->toBe(0);
})->with([
    'no explanation' => [fn () => null, ''],
    'no address' => [fn () => $this->contact->update(['email' => null, 'email_normalized' => null]), 'Asked'],
    'unsubscribed' => [fn () => app(OptOutOfMarketing::class)->byUser($this->admin, $this->contact), 'Asked'],
]);

test('only who may change the contact may note its consent', function () {
    $this->actingAs(staffMember(DefaultRole::FieldTechnician))
        ->post(route('communications.contacts.consent.store', $this->contact), ['wording' => 'Asked'])
        ->assertForbidden();
});

test('unsubscribing ends the consent for good, also after switching the emails on again', function () {
    ConsentRecord::factory()->for($this->contact)->create();
    app(OptOutOfMarketing::class)->byUser($this->admin, $this->contact);
    app(AllowMarketing::class)->handle($this->admin, $this->contact);

    expect(MarketingOptOut::query()->count())->toBe(0)->and(($this->agreed)())->toBeFalse();
});

test('a consent counts for its address only', function () {
    ConsentRecord::factory()->for($this->contact)->create();
    $this->contact->update(['email' => 'new@example.com', 'email_normalized' => 'new@example.com']);

    expect(($this->agreed)())->toBeFalse();
});

test('merging keeps a consent, unless one of the two unsubscribed', function (bool $isUnsubscribed) {
    $survivor = Contact::factory()->create(['email' => null, 'email_normalized' => null]);
    ConsentRecord::factory()->for($this->contact)->create();

    if ($isUnsubscribed) {
        MarketingOptOut::factory()->for($survivor)->create();
    }

    app(MergeContacts::class)->handle($this->admin, $survivor, $this->contact, new MergeChoices);
    $survivor->refresh()->update(['email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);
    MarketingOptOut::query()->delete();

    expect(($this->agreed)($survivor))->toBe(! $isUnsubscribed);
})->with([false, true]);

test('erasing a contact deletes the consent with its address', function () {
    ConsentRecord::factory()->for($this->contact)->create();

    app(EraseContact::class)->handle($this->admin, $this->contact);

    expect(ConsentRecord::query()->count())->toBe(0);
});

test('a tick in a website form is a consent with the text next to it', function (array $fields, bool $isAgreed) {
    Pipeline::factory()->default()->withStages()->create();
    $source = LeadSource::factory()->create([
        'name' => 'Quote form',
        'field_map' => ['name' => 'contact.first_name', 'email' => 'contact.email', 'news' => FieldTargets::MARKETING_CONSENT],
        'options' => ['fields' => [['name' => 'news', 'label' => 'Email me offers']]],
    ]);

    $this->postJson(route('leads.capture.store', $source->public_key), ['name' => 'Bea', 'email' => 'Bea@example.com', ...$fields])->assertAccepted();

    $bea = Contact::query()->where('email_normalized', 'bea@example.com')->sole();
    expect(($this->agreed)($bea))->toBe($isAgreed);

    if ($isAgreed) {
        expect(ConsentRecord::query()->sole())->source->toBe(ConsentSource::Form)->wording->toBe('Quote form: Email me offers');
    }
})->with([
    'ticked' => [['news' => '1'], true],
    'not ticked' => [[], false],
    'a no' => [['news' => 'No'], false],
]);

test('a form cannot bring back somebody who unsubscribed, or count before it is sent', function () {
    Pipeline::factory()->default()->withStages()->create();
    $source = LeadSource::factory()->create([
        'field_map' => ['email' => 'contact.email', 'news' => FieldTargets::MARKETING_CONSENT],
        'options' => ['keep_unfinished' => true],
    ]);
    app(OptOutOfMarketing::class)->byUser($this->admin, $this->contact);

    $this->postJson(route('leads.capture.store', $source->public_key), ['email' => 'ada@example.com', 'news' => '1'])->assertAccepted();
    $this->post(route('leads.capture.unfinished', $source->public_key), ['email' => 'bea@example.com', 'news' => '1', FormOptions::DRAFT_FIELD => str_repeat('ab', 16), FormOptions::CONSENT_FIELD => '1']);
    $this->travel(31)->minutes();
    $this->artisan('leads:unfinished')->assertSuccessful();

    expect(Contact::query()->where('email_normalized', 'bea@example.com')->exists())->toBeTrue()
        ->and(ConsentRecord::query()->count())->toBe(0);
});

test('an imported file brings consents along, a clear yes only', function () {
    Storage::fake(ImportRun::DISK);
    $this->actingAs($this->admin)->post(route('platform.imports.store'), [
        'importer' => 'contacts.contacts',
        'file' => UploadedFile::fake()->createWithContent('contacts.csv', "Name,Email,Accepts marketing\nAda,ada@example.com,yes\nBea,bea@example.com,no\nCid,cid@example.com,maybe\n"),
    ])->assertSessionHasNoErrors();
    $run = ImportRun::query()->sole();

    $this->put(route('platform.imports.start', $run), [
        'mapping' => ['contact.first_name', 'contact.email', 'communications.marketing_consent'],
        'options' => ['update_existing' => true],
    ])->assertSessionHasNoErrors();

    expect($run->refresh()->rejected_count)->toBe(0)
        ->and(ConsentRecord::query()->sole())->contact_id->toBe($this->contact->id)->source->toBe(ConsentSource::Import);
});

test('the contact page and the contacts list show who agreed', function () {
    ConsentRecord::factory()->for($this->contact)->create(['wording' => 'Asked in the shop']);
    Contact::factory()->create();
    $this->actingAs($this->admin);

    $this->get(route('contacts.show', $this->contact))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('panels', fn ($panels): bool => collect($panels)->firstWhere('key', 'communications.marketing')['props']['consent']['wording'] === 'Asked in the shop'));
    $this->get(route('contacts.index', ['filters' => [['filter' => 'communications.marketing_consent', 'operator' => 'is_true']]]))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('rows.data', 1)->where('rows.data.0.id', $this->contact->id));
    $this->get(route('contacts.index', ['filters' => [['filter' => 'communications.marketing_consent', 'operator' => 'is_false']]]))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('rows.data', 1)->whereNot('rows.data.0.id', $this->contact->id));
});
