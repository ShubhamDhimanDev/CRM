<?php

use App\Modules\Platform\Actions\CreateCustomField;
use App\Modules\Platform\Actions\UpdateCustomField;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Data\CustomFieldData;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\Site;

beforeEach(fn () => CustomFieldFixtures::setUp());

afterEach(fn () => CustomFieldFixtures::tearDown());

it('serves the definitions of a later request from the cache, in layout order', function () {
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->create(['key' => 'second', 'position' => 2]);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->create(['key' => 'first', 'position' => 1]);
    CustomField::factory()->forEntity(Site::ALIAS)->create(['key' => 'other']);
    app(CustomFields::class)->definitions(ServiceJob::ALIAS);
    $this->app->forgetScopedInstances();

    DB::enableQueryLog();
    $keys = app(CustomFields::class)->definitions(ServiceJob::ALIAS)->pluck('key')->all();

    expect($keys)->toBe(['first', 'second'])
        ->and(DB::getQueryLog())->toBe([]);
});

it('serves a definition change to the next request', function () {
    app(CustomFields::class)->definitions(ServiceJob::ALIAS);
    $this->app->forgetScopedInstances();

    app(CreateCustomField::class)->handle(null, new CustomFieldData(ServiceJob::ALIAS, 'registration', 'Registration', 'text'));
    $this->app->forgetScopedInstances();

    expect(app(CustomFields::class)->definitions(ServiceJob::ALIAS)->pluck('key')->all())->toBe(['registration']);
});

it('forgets definitions read inside a transaction that rolls back', function () {
    DB::beginTransaction();
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->create(['key' => 'uncommitted']);
    expect(app(CustomFields::class)->definitions(ServiceJob::ALIAS))->toHaveCount(1);
    DB::rollBack();

    expect(app(CustomFields::class)->definitions(ServiceJob::ALIAS))->toBeEmpty();
});

it('gives form rules and labels for the active fields, keyed custom_fields.<key>', function () {
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text(20)->required()->create(['key' => 'registration', 'label' => 'Registration']);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->select(['small', 'large'])->create(['key' => 'size', 'label' => 'Size']);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->archived()->create(['key' => 'legacy']);
    $customFields = app(CustomFields::class);

    $validator = Validator::make(
        ['custom_fields' => ['size' => 'huge']],
        $customFields->rulesFor(ServiceJob::ALIAS),
        [],
        $customFields->attributesFor(ServiceJob::ALIAS),
    );

    expect(array_keys($customFields->rulesFor(ServiceJob::ALIAS)))->toBe(['custom_fields', 'custom_fields.registration', 'custom_fields.size'])
        ->and($validator->errors()->toArray())->toBe([
            'custom_fields.registration' => ['The Registration field is required.'],
            'custom_fields.size' => ['The selected Size is invalid.'],
        ]);
});

it('keeps a record\'s archived option valid in the form rules', function () {
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->select(['small', 'large'])->create(['key' => 'size']);
    $job = ServiceJob::query()->create(['name' => 'Service']);
    $job->saveCustomFields(['size' => 'large']);
    app(UpdateCustomField::class)->handle(null, $field, new CustomFieldData(ServiceJob::ALIAS, 'size', $field->label, 'select', options: [
        ['value' => 'small', 'label' => 'Small'],
        ['value' => 'large', 'label' => 'Large', 'archived' => true],
    ]));
    $customFields = app(CustomFields::class);

    $data = ['custom_fields' => ['size' => 'large']];

    expect(Validator::make($data, $customFields->rulesFor(ServiceJob::ALIAS, $job->fresh()))->passes())->toBeTrue()
        ->and(Validator::make($data, $customFields->rulesFor(ServiceJob::ALIAS))->passes())->toBeFalse();
});
