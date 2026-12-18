<?php

use App\Modules\Platform\Actions\CreateCustomField;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Data\CustomFieldData;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\Site;

beforeEach(fn () => CustomFieldFixtures::setUp());

afterEach(fn () => CustomFieldFixtures::tearDown());

/**
 * The validation errors of a failed create, keyed by attribute.
 *
 * @return array<string, list<string>>
 */
function createFieldErrors(CustomFieldData $data): array
{
    try {
        app(CreateCustomField::class)->handle(null, $data);
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    throw new RuntimeException('The field was created.');
}

it('defines a field, records who defined it and makes it readable at once', function () {
    $admin = adminUser();

    $field = app(CreateCustomField::class)->handle($admin, new CustomFieldData(
        entity: ServiceJob::ALIAS,
        key: 'tyre_size',
        label: 'Tyre size',
        type: 'select',
        options: [['value' => '17_inch', 'label' => '17"'], ['value' => '18_inch', 'label' => '18"']],
        isRequired: true,
        helpText: 'As printed on the sidewall.',
        group: 'Vehicle',
        showOnDocuments: true,
    ));

    expect($field->fresh())
        ->entity->toBe(ServiceJob::ALIAS)
        ->key->toBe('tyre_size')
        ->type->toBe('select')
        ->is_required->toBeTrue()
        ->show_on_documents->toBeTrue()
        ->position->toBe(0)
        ->created_by->toBe($admin->id)
        ->updated_by->toBe($admin->id);

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.custom_field.created')
        ->actor_id->toBe($admin->id)
        ->subject_type->toBe('platform.custom_field')
        ->subject_id->toBe($field->id)
        ->subject_label->toBe('Tyre size')
        ->and(AuditLog::query()->sole()->diff['after'])->toMatchArray([
            'entity' => ServiceJob::ALIAS,
            'key' => 'tyre_size',
            'type' => 'select',
            'is_required' => true,
            'position' => 0,
        ]);

    expect(app(CustomFields::class)->field(ServiceJob::ALIAS, 'tyre_size')?->id)->toBe($field->id);
});

it('adds each new field after the entity\'s other fields', function () {
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->create(['position' => 4]);
    CustomField::factory()->forEntity(Site::ALIAS)->create(['position' => 9]);

    $field = app(CreateCustomField::class)->handle(null, new CustomFieldData(ServiceJob::ALIAS, 'notes', 'Notes', 'text'));

    expect($field->position)->toBe(5);
});

it('refuses a key the entity already uses', function () {
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->create(['key' => 'colour']);

    expect(createFieldErrors(new CustomFieldData(ServiceJob::ALIAS, 'colour', 'Colour', 'text')))
        ->toHaveKey('key')
        ->and(CustomField::query()->count())->toBe(1)
        ->and(AuditLog::query()->exists())->toBeFalse();
});

it('allows the same key on another entity', function () {
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->create(['key' => 'colour']);

    $field = app(CreateCustomField::class)->handle(null, new CustomFieldData(Site::ALIAS, 'colour', 'Colour', 'text'));

    expect($field->exists)->toBeTrue()
        ->and(CustomField::query()->where('key', 'colour')->count())->toBe(2);
});

it('refuses a malformed key', function (string $key) {
    expect(createFieldErrors(new CustomFieldData(ServiceJob::ALIAS, $key, 'Label', 'text')))->toHaveKey('key');
})->with([
    'upper case' => 'TyreSize',
    'leading digit' => '1st_owner',
    'dash' => 'tyre-size',
    'space' => 'tyre size',
    'longer than 64' => str_repeat('a', 65),
]);

it('refuses an entity that takes no custom fields', function (string $entity) {
    expect(createFieldErrors(new CustomFieldData($entity, 'notes', 'Notes', 'text')))->toHaveKey('entity');
})->with([
    'not registered' => 'testing.unknown',
    'registered without custom fields' => CustomFieldFixtures::NOTE_ALIAS,
]);

it('refuses a type that is not registered', function () {
    expect(createFieldErrors(new CustomFieldData(ServiceJob::ALIAS, 'vin', 'VIN', 'vin')))->toHaveKey('type');
});

it('validates the type settings and options by type', function (string $type, ?array $config, ?array $options, string $errorKey) {
    expect(createFieldErrors(new CustomFieldData(ServiceJob::ALIAS, 'field', 'Field', $type, $config, $options)))->toHaveKey($errorKey);
})->with([
    'text longer than 255' => ['text', ['max_length' => 256], null, 'config.max_length'],
    'text with an unknown setting' => ['text', ['decimals' => 2], null, 'config'],
    'text with options' => ['text', null, [['value' => 'a', 'label' => 'A']], 'options'],
    'number with 7 decimals' => ['number', ['decimals' => 7], null, 'config.decimals'],
    'number with a non-numeric minimum' => ['number', ['min' => 'low'], null, 'config.min'],
    'number with its minimum above its maximum' => ['number', ['min' => 10, 'max' => 1], null, 'config.max'],
    'date with its absolute minimum after its maximum' => ['date', ['min' => '2027-01-01', 'max' => '2026-01-01'], null, 'config.max'],
    'date with a malformed bound' => ['date', ['min' => 'tomorrow'], null, 'config.min'],
    'date with an impossible bound' => ['date', ['max' => '2026-02-30'], null, 'config.max'],
    'select without options' => ['select', null, null, 'options'],
    'select with a duplicate option value' => ['select', null, [['value' => 'a', 'label' => 'A'], ['value' => 'a', 'label' => 'B']], 'options.1.value'],
    'select with a non-slug option value' => ['select', null, [['value' => 'Big One', 'label' => 'Big']], 'options.0.value'],
    'select with an option value longer than 64' => ['select', null, [['value' => str_repeat('a', 65), 'label' => 'A']], 'options.0.value'],
    'select with a malformed colour' => ['select', null, [['value' => 'a', 'label' => 'A', 'colour' => 'red']], 'options.0.colour'],
    'select option without a label' => ['select', null, [['value' => 'a']], 'options.0.label'],
    'multi-select allowing no selections' => ['multi_select', ['max_selections' => 0], [['value' => 'a', 'label' => 'A']], 'config.max_selections'],
    'boolean with settings' => ['boolean', ['max_length' => 5], null, 'config'],
]);

it('accepts the type settings each core type declares', function (string $type, ?array $config, ?array $options) {
    $field = app(CreateCustomField::class)->handle(null, new CustomFieldData(ServiceJob::ALIAS, 'field', 'Field', $type, $config, $options));

    expect($field->config)->toBe($config)
        ->and($field->options)->toBe($options);
})->with([
    'text' => ['text', ['max_length' => 20], null],
    'number' => ['number', ['min' => 0, 'max' => 100, 'decimals' => 2], null],
    'number with equal bounds' => ['number', ['min' => 5, 'max' => 5], null],
    'number with only a maximum' => ['number', ['max' => -5], null],
    'date with a relative minimum after an absolute maximum' => ['date', ['min' => 'today +1 year', 'max' => '2026-01-01'], null],
    'date with relative bounds' => ['date', ['min' => 'today -1 year', 'max' => 'today +30 days'], null],
    'date with absolute bounds' => ['date', ['min' => '2026-01-01', 'max' => '2026-12-31'], null],
    'select' => ['select', null, [['value' => 'small', 'label' => 'Small', 'colour' => '#00AA00', 'archived' => false]]],
    'multi-select' => ['multi_select', ['max_selections' => 2], [['value' => 'red', 'label' => 'Red'], ['value' => 'blue', 'label' => 'Blue']]],
    'boolean' => ['boolean', null, null],
]);

it('names the allowed settings when a setting is unknown', function (string $type, array $config, string $message) {
    expect(createFieldErrors(new CustomFieldData(ServiceJob::ALIAS, 'field', 'Field', $type, $config)))->toBe(['config' => [$message]]);
})->with([
    'a type with settings' => ['number', ['max_length' => 5], 'The number type does not have the setting max_length; allowed settings: min, max, decimals.'],
    'a type without settings' => ['boolean', ['default' => true], 'The boolean type has no settings; remove: default.'],
]);

it('reports a key taken by a concurrent create as a key error', function () {
    CustomField::creating(function (CustomField $field): void {
        DB::table('custom_fields')->insert([
            'entity' => $field->entity,
            'key' => $field->key,
            'label' => 'Created at the same time',
            'type' => 'text',
            'is_required' => false,
            'position' => 0,
            'show_on_documents' => false,
        ]);
    });

    expect(createFieldErrors(new CustomFieldData(ServiceJob::ALIAS, 'colour', 'Colour', 'text')))
        ->toBe(['key' => ['The key has already been taken.']])
        ->and(AuditLog::query()->exists())->toBeFalse();
});
