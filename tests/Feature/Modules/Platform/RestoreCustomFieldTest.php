<?php

use App\Modules\Platform\Actions\RestoreCustomField;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\CustomField;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;

beforeEach(fn () => CustomFieldFixtures::setUp());

afterEach(fn () => CustomFieldFixtures::tearDown());

it('brings an archived field back', function () {
    $admin = adminUser();
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->archived()->create();

    app(RestoreCustomField::class)->handle($admin, $field);

    expect($field->fresh()->isArchived())->toBeFalse()
        ->and(app(CustomFields::class)->definitions(ServiceJob::ALIAS)->pluck('id')->all())->toBe([$field->id]);

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.custom_field.restored')
        ->actor_id->toBe($admin->id)
        ->subject_id->toBe($field->id);
});

it('records nothing when the field is active', function () {
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->create();

    app(RestoreCustomField::class)->handle(null, $field);

    expect(AuditLog::query()->exists())->toBeFalse();
});
