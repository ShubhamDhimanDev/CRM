<?php

use App\Modules\Automation\Jobs\EvaluateTrigger;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Leads\Actions\AlertHighScore;
use App\Modules\Leads\Data\Settings\LeadScoringSettings;
use App\Modules\Leads\Listeners\NotifyNewLeadOwner;
use App\Modules\Leads\Models\LeadScore;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\ImportRun;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(ImportRun::DISK);
    storeSettings(RegionalSettings::class, ['locale' => 'en_AU', 'currency' => 'AUD']);
    $this->office = salesOffice();
    Pipeline::factory()->default()->withStages()->create();
    $this->source = LeadSource::factory()->import()->create();
    $this->import = function (string $csv): ImportRun {
        ($this->upload)($csv)->assertSessionHasNoErrors();
        $run = ImportRun::query()->sole();
        $this->put(route('platform.imports.start', $run), [
            'mapping' => ['contact.first_name', 'contact.email'],
            'options' => ['source_id' => (string) $this->source->id, 'owner_id' => (string) $this->office['agent']->id],
        ])->assertSessionHasNoErrors();

        return $run->refresh();
    };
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

test('an imported lead queues no alert and no automation of its own', function () {
    Queue::fake([EvaluateTrigger::class, CallQueuedListener::class]);
    $this->actingAs($this->office['admin']);

    expect(($this->import)("Name,Email\nAda,ada@example.com\nBea,bea@example.com\n")->created_count)->toBe(2);

    Queue::assertNotPushed(EvaluateTrigger::class);
    Queue::assertNotPushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === NotifyNewLeadOwner::class);
});

test('imported leads have their score when the import ends, and nobody is told', function () {
    storeSettings(LeadScoringSettings::class, ['rules' => [
        ['kind' => 'source', 'field' => null, 'values' => [(string) $this->source->id], 'at_least' => null, 'points' => 90],
    ]]);
    $this->actingAs($this->office['admin']);

    ($this->import)("Name,Email\nAda,ada@example.com\nBea,bea@example.com\n");

    expect(LeadScore::query()->pluck('score')->all())->toBe([90, 90])
        ->and(DatabaseNotification::query()->where('data->type_key', AlertHighScore::TYPE)->count())->toBe(0);
});

test('the import page is for those who may import something', function (string $role) {
    $this->actingAs($this->office[$role])->get(route('platform.imports.index'))->assertForbidden();
})->with(['manager', 'agent', 'technician']);

test('accounts can import ad spend and nothing else', function () {
    $importers = $this->actingAs($this->office['accounts'])->get(route('platform.imports.index'))->assertOk()->inertiaProps('importers');

    expect(array_column($importers, 'key'))->toBe(['reporting.ad_spend']);
});
