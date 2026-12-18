<?php

use App\Modules\Platform\Actions\UpdateCustomField;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Data\CustomFieldData;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\Site;

beforeEach(fn () => CustomFieldFixtures::setUp());

afterEach(fn () => CustomFieldFixtures::tearDown());

/**
 * The definition data of a field with some values replaced.
 *
 * @param  array<string, mixed>  $changes
 */
function customFieldDataOf(CustomField $field, array $changes = []): CustomFieldData
{
    return new CustomFieldData(...[
        'entity' => $field->entity,
        'key' => $field->key,
        'label' => $field->label,
        'type' => $field->type,
        'config' => $field->config,
        'options' => $field->options,
        'isRequired' => $field->is_required,
        'helpText' => $field->help_text,
        'group' => $field->group,
        'showOnDocuments' => $field->show_on_documents,
        ...$changes,
    ]);
}

it('changes a field and records the changed attributes only', function () {
    $admin = adminUser();
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->text(50)->create(['label' => 'Registration']);
    app(CustomFields::class)->definitions(ServiceJob::ALIAS);

    app(UpdateCustomField::class)->handle($admin, $field, customFieldDataOf($field, [
        'label' => 'Number plate',
        'config' => ['max_length' => 10],
        'isRequired' => true,
    ]));

    expect($field->fresh())
        ->label->toBe('Number plate')
        ->config->toBe(['max_length' => 10])
        ->is_required->toBeTrue()
        ->updated_by->toBe($admin->id);

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.custom_field.updated')
        ->actor_id->toBe($admin->id)
        ->subject_id->toBe($field->id)
        ->diff->toBe([
            'before' => ['label' => 'Registration', 'config' => ['max_length' => 50], 'is_required' => false],
            'after' => ['label' => 'Number plate', 'config' => ['max_length' => 10], 'is_required' => true],
        ]);

    expect(app(CustomFields::class)->field(ServiceJob::ALIAS, $field->key)?->label)->toBe('Number plate');
});

it('records nothing when nothing changes', function () {
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->select()->create();

    app(UpdateCustomField::class)->handle(null, $field, customFieldDataOf($field));

    expect(AuditLog::query()->exists())->toBeFalse();
});

it('refuses to change the entity, key or type', function (array $changes, string $errorKey) {
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->create(['key' => 'registration']);

    expect(fn () => app(UpdateCustomField::class)->handle(null, $field, customFieldDataOf($field, $changes)))
        ->toThrow(function (ValidationException $exception) use ($errorKey): void {
            expect($exception->errors())->toHaveKey($errorKey);
        });

    expect($field->fresh()->only(['entity', 'key', 'type']))->toBe(['entity' => ServiceJob::ALIAS, 'key' => 'registration', 'type' => 'text'])
        ->and(AuditLog::query()->exists())->toBeFalse();
})->with([
    'entity' => [['entity' => Site::ALIAS], 'entity'],
    'key' => [['key' => 'plate'], 'key'],
    'type' => [['type' => 'number'], 'type'],
]);

it('refuses to remove an option', function () {
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->select(['small', 'large'])->create();

    expect(fn () => app(UpdateCustomField::class)->handle(null, $field, customFieldDataOf($field, [
        'options' => [['value' => 'small', 'label' => 'Small']],
    ])))->toThrow(ValidationException::class, 'Options cannot be removed; archive them instead. Missing: large.');

    expect($field->fresh()->optionValues())->toBe(['small', 'large']);
});

it('archives, relabels and adds options', function () {
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->select(['small', 'large'])->create();

    app(UpdateCustomField::class)->handle(null, $field, customFieldDataOf($field, [
        'options' => [
            ['value' => 'small', 'label' => 'Compact'],
            ['value' => 'large', 'label' => 'Large', 'archived' => true],
            ['value' => 'medium', 'label' => 'Medium'],
        ],
    ]));

    expect($field->fresh())
        ->optionValues()->toBe(['small', 'medium'])
        ->optionValues(includeArchived: true)->toBe(['small', 'large', 'medium'])
        ->optionLabel('small')->toBe('Compact');
});

it('validates the new settings by the field type', function () {
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->number()->create();

    expect(fn () => app(UpdateCustomField::class)->handle(null, $field, customFieldDataOf($field, ['config' => ['decimals' => 9]])))
        ->toThrow(function (ValidationException $exception): void {
            expect($exception->errors())->toHaveKey('config.decimals');
        });
});
