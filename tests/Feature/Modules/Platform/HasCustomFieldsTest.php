<?php

use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\Site;

beforeEach(fn () => CustomFieldFixtures::setUp());

afterEach(fn () => CustomFieldFixtures::tearDown());

it('writes values through the model and reads them back by key', function () {
    $admin = adminUser();
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->create(['key' => 'registration', 'position' => 0]);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->multiSelect(['red', 'blue'])->create(['key' => 'colours', 'position' => 1]);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->boolean()->create(['key' => 'warranty', 'position' => 2]);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->archived()->create(['key' => 'legacy', 'position' => 3]);
    $job = ServiceJob::query()->create(['name' => 'Service']);

    $job->saveCustomFields(['registration' => 'AB12 CDE', 'colours' => ['blue']], $admin);

    expect($job->customField('registration'))->toBe('AB12 CDE')
        ->and($job->customField('colours'))->toBe(['blue'])
        ->and($job->customField('warranty'))->toBeNull()
        ->and($job->customField('legacy'))->toBeNull()
        ->and($job->customFields())->toBe(['registration' => 'AB12 CDE', 'colours' => ['blue'], 'warranty' => null])
        ->and(AuditLog::query()->sole()->actor_id)->toBe($admin->id);
});

it('reports invalid values from the model under the field key', function () {
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->number()->create(['key' => 'mileage']);

    expect(fn () => ServiceJob::query()->create(['name' => 'Service'])->saveCustomFields(['mileage' => 'far']))
        ->toThrow(function (ValidationException $exception): void {
            expect(array_keys($exception->errors()))->toBe(['custom_fields.mileage']);
        });
});

it('refuses to read a key the entity does not define', function () {
    CustomField::factory()->forEntity(Site::ALIAS)->text()->create(['key' => 'registration']);

    expect(fn () => ServiceJob::query()->create(['name' => 'Service'])->customField('registration'))
        ->toThrow(InvalidArgumentException::class, '[testing.service_job] has no custom field [registration].');
});

it('loads the values of a page of records in one query per value table', function () {
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->create(['key' => 'registration']);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->multiSelect()->create(['key' => 'colours']);

    foreach (['One', 'Two', 'Three'] as $name) {
        ServiceJob::query()->create(['name' => $name])->saveCustomFields(['registration' => $name, 'colours' => ['red']]);
    }

    $jobs = ServiceJob::query()->with(['customFieldValues', 'customFieldMultiValues'])->orderBy('id')->get();

    DB::enableQueryLog();
    $values = $jobs->map(fn (ServiceJob $job): array => $job->customFields())->all();

    expect(DB::getQueryLog())->toBe([])
        ->and(array_column($values, 'registration'))->toBe(['One', 'Two', 'Three']);
});

it('keeps the values of a soft-deleted record and purges them on force delete', function () {
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->create(['key' => 'registration']);
    $multi = CustomField::factory()->forEntity(ServiceJob::ALIAS)->multiSelect()->create(['key' => 'colours']);
    $job = ServiceJob::query()->create(['name' => 'Service']);
    $job->saveCustomFields(['registration' => 'AB12 CDE', 'colours' => ['red']]);

    $job->delete();

    expect(DB::table('custom_field_values')->where('field_id', $field->id)->exists())->toBeTrue();

    $job->forceDelete();

    expect(DB::table('custom_field_values')->where('field_id', $field->id)->exists())->toBeFalse()
        ->and(DB::table('custom_field_multi_values')->where('field_id', $multi->id)->exists())->toBeFalse();
});

it('purges only the deleted record\'s values when records of other entities share its id', function () {
    CustomField::factory()->forEntity(Site::ALIAS)->text()->create(['key' => 'reference']);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->create(['key' => 'reference']);
    $site = Site::query()->create(['name' => 'Depot']);
    $job = ServiceJob::query()->create(['name' => 'Service']);
    $site->saveCustomFields(['reference' => 'SITE-1']);
    $job->saveCustomFields(['reference' => 'JOB-1']);

    $site->delete();

    expect(DB::table('custom_field_values')->pluck('value_string')->all())->toBe(['JOB-1'])
        ->and($job->fresh()->customField('reference'))->toBe('JOB-1');
});
