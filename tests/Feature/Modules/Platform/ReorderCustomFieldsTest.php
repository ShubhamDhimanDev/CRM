<?php

use App\Modules\Platform\Actions\ReorderCustomFields;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\Site;

beforeEach(fn () => CustomFieldFixtures::setUp());

afterEach(fn () => CustomFieldFixtures::tearDown());

it('orders the active fields as given, archived fields after them, and audits the moves once', function () {
    $admin = adminUser();
    $fields = CustomField::factory()->forEntity(ServiceJob::ALIAS)->sequence(
        ['key' => 'make', 'position' => 0],
        ['key' => 'model', 'position' => 1],
        ['key' => 'colour', 'position' => 2, 'archived_at' => now()],
        ['key' => 'year', 'position' => 3],
    )->count(4)->create();
    [$make, $model, , $year] = $fields->all();

    app(ReorderCustomFields::class)->handle($admin, ServiceJob::ALIAS, [$year->id, $make->id, $model->id]);

    expect(app(CustomFields::class)->definitions(ServiceJob::ALIAS, withArchived: true)->pluck('key')->all())
        ->toBe(['year', 'make', 'model', 'colour']);

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.custom_field.reordered')
        ->actor_id->toBe($admin->id)
        ->subject_label->toBe(ServiceJob::ALIAS)
        ->diff->toBe([
            'before' => ['year' => 3, 'make' => 0, 'model' => 1, 'colour' => 2],
            'after' => ['year' => 0, 'make' => 1, 'model' => 2, 'colour' => 3],
        ]);
});

it('records nothing when the order does not change', function () {
    $fields = CustomField::factory()->forEntity(ServiceJob::ALIAS)->sequence(['position' => 0], ['position' => 1])->count(2)->create();

    app(ReorderCustomFields::class)->handle(null, ServiceJob::ALIAS, $fields->modelKeys());

    expect(AuditLog::query()->exists())->toBeFalse();
});

it('refuses ids that are not exactly the entity\'s active fields', function (Closure $ids) {
    $first = CustomField::factory()->forEntity(ServiceJob::ALIAS)->create(['position' => 0]);
    $second = CustomField::factory()->forEntity(ServiceJob::ALIAS)->create(['position' => 1]);
    $archived = CustomField::factory()->forEntity(ServiceJob::ALIAS)->archived()->create(['position' => 2]);
    $otherEntity = CustomField::factory()->forEntity(Site::ALIAS)->create();

    expect(fn () => app(ReorderCustomFields::class)->handle(null, ServiceJob::ALIAS, $ids($first, $second, $archived, $otherEntity)))
        ->toThrow(ValidationException::class, 'List every active custom field of this record type exactly once.');

    expect([$first->fresh()->position, $second->fresh()->position])->toBe([0, 1]);
})->with([
    'one missing' => fn (CustomField $first): array => [$first->id],
    'a duplicate' => fn (CustomField $first, CustomField $second): array => [$second->id, $first->id, $first->id],
    'an archived field' => fn (CustomField $first, CustomField $second, CustomField $archived): array => [$second->id, $first->id, $archived->id],
    'another entity\'s field' => fn (CustomField $first, CustomField $second, CustomField $archived, CustomField $other): array => [$second->id, $first->id, $other->id],
]);
