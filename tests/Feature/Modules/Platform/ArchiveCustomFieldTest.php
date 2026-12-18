<?php

use App\Modules\Platform\Actions\ArchiveCustomField;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\CustomField;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;

beforeEach(fn () => CustomFieldFixtures::setUp());

afterEach(fn () => CustomFieldFixtures::tearDown());

it('hides an archived field from the active definitions and keeps its values', function () {
    $admin = adminUser();
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->create(['key' => 'registration']);
    $job = ServiceJob::query()->create(['name' => 'Brake check']);
    $job->saveCustomFields(['registration' => 'AB12 CDE']);

    app(ArchiveCustomField::class)->handle($admin, $field);

    expect($field->fresh()->isArchived())->toBeTrue()
        ->and(app(CustomFields::class)->definitions(ServiceJob::ALIAS))->toBeEmpty()
        ->and(app(CustomFields::class)->definitions(ServiceJob::ALIAS, withArchived: true)->pluck('key')->all())->toBe(['registration'])
        ->and($job->fresh()->customField('registration'))->toBe('AB12 CDE');

    expect(AuditLog::query()->where('event', 'platform.custom_field.archived')->sole())
        ->actor_id->toBe($admin->id)
        ->subject_id->toBe($field->id);
});

it('records nothing when the field is already archived', function () {
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->archived()->create();

    app(ArchiveCustomField::class)->handle(null, $field);

    expect(AuditLog::query()->exists())->toBeFalse();
});
