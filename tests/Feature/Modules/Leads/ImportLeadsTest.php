<?php

use App\Modules\Contacts\Models\Contact;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\ImportRun;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(ImportRun::DISK);
    storeSettings(RegionalSettings::class, ['locale' => 'en_AU', 'currency' => 'AUD']);
    $this->office = salesOffice();
    Pipeline::factory()->default()->withStages()->create();
    $this->source = LeadSource::factory()->import()->create();
    $this->upload = fn (string $csv) => $this->post(route('platform.imports.store'), ['importer' => 'leads.deals', 'file' => UploadedFile::fake()->createWithContent('leads.csv', $csv)]);
});

test('an admin imports leads; a bad row is reported and a known contact keeps its details', function () {
    $known = Contact::factory()->create(['first_name' => 'Ada', 'display_name' => 'Ada', 'email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);
    $this->actingAs($this->office['admin']);
    ($this->upload)("Name,Email,Amount\nSomeone,ada@example.com,100\nBea,bea@example.com,250.50\nCid,not-an-email,1\n")->assertSessionHasNoErrors();
    $run = ImportRun::query()->sole();

    $this->put(route('platform.imports.start', $run), [
        'mapping' => ['contact.first_name', 'contact.email', 'deal.value'],
        'options' => ['source_id' => (string) $this->source->id, 'owner_id' => (string) $this->office['agent']->id, 'update_existing' => true],
    ])->assertSessionHasNoErrors();

    expect($run->refresh()->only(['processed_rows', 'created_count', 'rejected_count']))->toBe(['processed_rows' => 3, 'created_count' => 2, 'rejected_count' => 1])
        ->and($known->refresh()->first_name)->toBe('Ada')
        ->and(Deal::query()->where('contact_id', $known->id)->sole()->owner_id)->toBe($this->office['agent']->id)
        ->and(Contact::query()->where('email', 'bea@example.com')->exists())->toBeTrue()
        ->and(Contact::query()->where('first_name', 'Cid')->exists())->toBeFalse();

    expect($this->get($run->reportUrl())->assertOk()->streamedContent())->toContain('not-an-email');
    $this->actingAs(staffMember(DefaultRole::Admin))->get($run->reportUrl())->assertNotFound();
});

test('only an admin imports leads', function (string $role) {
    $this->actingAs($this->office[$role]);

    ($this->upload)("Name\nAda\n")->assertForbidden();
    expect(ImportRun::query()->count())->toBe(0);
})->with(['manager', 'agent', 'accounts', 'technician']);

test('the import page is for those who may import something', function (string $role) {
    $this->actingAs($this->office[$role])->get(route('platform.imports.index'))->assertForbidden();
})->with(['manager', 'agent', 'technician']);

test('accounts can import ad spend and nothing else', function () {
    $importers = $this->actingAs($this->office['accounts'])->get(route('platform.imports.index'))->assertOk()->inertiaProps('importers');

    expect(array_column($importers, 'key'))->toBe(['reporting.ad_spend']);
});
