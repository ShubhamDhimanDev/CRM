<?php

use App\Modules\Platform\Actions\UpdateCustomField;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Data\CustomFieldData;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\CustomField;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\Site;

beforeEach(fn () => CustomFieldFixtures::setUp());

afterEach(fn () => CustomFieldFixtures::tearDown());

it('returns the formatted values of the fields shown on documents, in layout order', function () {
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->select(['small', 'large'])->onDocuments()->create(['key' => 'size', 'label' => 'Size', 'position' => 2]);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->onDocuments()->create(['key' => 'registration', 'label' => 'Registration', 'position' => 0]);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->boolean()->onDocuments()->create(['key' => 'warranty', 'label' => 'Warranty', 'position' => 1]);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->create(['key' => 'internal_note', 'position' => 3]);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->onDocuments()->create(['key' => 'empty_one', 'position' => 4]);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->onDocuments()->archived()->create(['key' => 'legacy', 'position' => 5]);
    $job = ServiceJob::query()->create(['name' => 'Service']);
    $job->saveCustomFields(['registration' => 'AB12 CDE', 'size' => 'large', 'warranty' => false, 'internal_note' => 'Secret']);

    expect(app(CustomFields::class)->documentValues($job))->toBe([
        ['key' => 'registration', 'label' => 'Registration', 'value' => 'AB12 CDE'],
        ['key' => 'warranty', 'label' => 'Warranty', 'value' => 'No'],
        ['key' => 'size', 'label' => 'Size', 'value' => 'Large'],
    ]);
});

it('returns nothing for a record type that does not print on documents', function () {
    CustomField::factory()->forEntity(Site::ALIAS)->text()->onDocuments()->create(['key' => 'registration']);
    $site = Site::query()->create(['name' => 'Depot']);
    $site->saveCustomFields(['registration' => 'AB12 CDE']);

    expect(app(CustomFields::class)->documentValues($site))->toBe([]);
});

it('audits flagging a field for documents and prints it from then on', function () {
    $admin = adminUser();
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->create(['key' => 'registration', 'label' => 'Registration']);
    $job = ServiceJob::query()->create(['name' => 'Service']);
    $job->saveCustomFields(['registration' => 'AB12 CDE']);

    expect(app(CustomFields::class)->documentValues($job))->toBe([]);

    app(UpdateCustomField::class)->handle($admin, $field, new CustomFieldData(
        entity: ServiceJob::ALIAS,
        key: 'registration',
        label: 'Registration',
        type: 'text',
        showOnDocuments: true,
    ));

    expect(app(CustomFields::class)->documentValues($job))->toBe([['key' => 'registration', 'label' => 'Registration', 'value' => 'AB12 CDE']])
        ->and(AuditLog::query()->where('event', 'platform.custom_field.updated')->sole())
        ->actor_id->toBe($admin->id)
        ->diff->toBe(['before' => ['show_on_documents' => false], 'after' => ['show_on_documents' => true]]);
});
