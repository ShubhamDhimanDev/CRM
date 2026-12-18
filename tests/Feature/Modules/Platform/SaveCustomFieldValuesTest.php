<?php

use App\Modules\Platform\Actions\SaveCustomFieldValues;
use App\Modules\Platform\Actions\UpdateCustomField;
use App\Modules\Platform\Contracts\CustomFieldTypeRegistry;
use App\Modules\Platform\Contracts\CustomFieldTypes\TextType;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\CustomFieldData;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\CustomField;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\Site;

beforeEach(function () {
    CustomFieldFixtures::setUp();
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'UTC'));
});

afterEach(fn () => CustomFieldFixtures::tearDown());

/**
 * The validation errors of a failed save, keyed by attribute.
 *
 * @param  array<string, mixed>  $values
 * @return array<string, list<string>>
 */
function saveValuesErrors(ServiceJob $job, array $values): array
{
    try {
        app(SaveCustomFieldValues::class)->handle($job, $values);
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    throw new RuntimeException('The values were saved.');
}

/**
 * The stored single-value row of a field on a record, without ids and timestamps.
 *
 * @return array<string, mixed>|null
 */
function storedValueRow(CustomField $field, int $entityId): ?array
{
    $row = DB::table('custom_field_values')->where('field_id', $field->id)->where('entity_id', $entityId)->first();

    return $row === null ? null : [
        'value_string' => $row->value_string,
        'value_number' => $row->value_number === null ? null : (float) $row->value_number,
        'value_date' => $row->value_date,
        'value_bool' => $row->value_bool === null ? null : (bool) $row->value_bool,
    ];
}

it('stores each type in its own typed column and reads it back', function (Closure $field, mixed $submitted, array $row, mixed $read) {
    $field = $field()->create(['key' => 'answer']);
    $job = ServiceJob::query()->create(['name' => 'Wheel alignment']);

    app(SaveCustomFieldValues::class)->handle($job, ['answer' => $submitted]);

    expect(storedValueRow($field, $job->id))->toBe($row)
        ->and($job->fresh()->customField('answer'))->toBe($read);
})->with([
    'text, trimmed' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->text(), '  AB12 CDE ', ['value_string' => 'AB12 CDE', 'value_number' => null, 'value_date' => null, 'value_bool' => null], 'AB12 CDE'],
    'number with decimals' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->number(decimals: 2), '12.5', ['value_string' => null, 'value_number' => 12.5, 'value_date' => null, 'value_bool' => null], '12.50'],
    'number without decimals given as an int' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->number(decimals: 0), 4, ['value_string' => null, 'value_number' => 4.0, 'value_date' => null, 'value_bool' => null], '4'],
    'date' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->date(), '2026-03-09', ['value_string' => null, 'value_number' => null, 'value_date' => '2026-03-09', 'value_bool' => null], '2026-03-09'],
    'select' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->select(), 'medium', ['value_string' => 'medium', 'value_number' => null, 'value_date' => null, 'value_bool' => null], 'medium'],
    'boolean false is a value' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->boolean(), false, ['value_string' => null, 'value_number' => null, 'value_date' => null, 'value_bool' => false], false],
    'boolean from a form string' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->boolean(), '1', ['value_string' => null, 'value_number' => null, 'value_date' => null, 'value_bool' => true], true],
]);

it('stores one row per selected option and reads them in option order', function () {
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->multiSelect(['red', 'green', 'blue'])->create(['key' => 'colours']);
    $job = ServiceJob::query()->create(['name' => 'Respray']);

    app(SaveCustomFieldValues::class)->handle($job, ['colours' => ['blue', 'red', 'blue']]);

    expect(DB::table('custom_field_multi_values')->where('field_id', $field->id)->orderBy('value')->pluck('value')->all())->toBe(['blue', 'red'])
        ->and(DB::table('custom_field_values')->count())->toBe(0)
        ->and($job->fresh()->customField('colours'))->toBe(['red', 'blue']);

    app(SaveCustomFieldValues::class)->handle($job, ['colours' => ['green', 'blue']]);

    expect(DB::table('custom_field_multi_values')->where('field_id', $field->id)->orderBy('value')->pluck('value')->all())->toBe(['blue', 'green']);
});

it('rejects values that do not fit the type or its settings, keyed per field', function (Closure $field, mixed $submitted, string $message) {
    $field()->create(['key' => 'answer', 'label' => 'Answer']);
    $job = ServiceJob::query()->create(['name' => 'Service']);

    expect(saveValuesErrors($job, ['answer' => $submitted]))->toBe(['custom_fields.answer' => [$message]])
        ->and(DB::table('custom_field_values')->count() + DB::table('custom_field_multi_values')->count())->toBe(0)
        ->and(AuditLog::query()->exists())->toBeFalse();
})->with([
    'text that is not a string' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->text(), ['AB'], 'The Answer field must be a string.'],
    'text longer than its max length' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->text(5), 'ABCDEF', 'The Answer field must not be greater than 5 characters.'],
    'number that is not numeric' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->number(), 'twelve', 'The Answer field must be a number.'],
    'number with too many decimals' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->number(decimals: 1), '1.25', 'The Answer field must have 0-1 decimal places.'],
    'number below its minimum' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->number(min: 10), '9', 'The Answer field must be at least 10.'],
    'number above its maximum' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->number(max: 10), '11', 'The Answer field must not be greater than 10.'],
    'date in another format' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->date(), '09/03/2026', 'The Answer field must match the format Y-m-d.'],
    'date before its absolute minimum' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->date(min: '2026-01-01'), '2025-12-31', 'The Answer field must be a date after or equal to 2026-01-01.'],
    'date after its relative maximum' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->date(max: 'today +2 days'), '2026-12-18', 'The Answer field must be a date before or equal to 2026-12-17.'],
    'select of an unknown option' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->select(['small', 'large']), 'huge', 'The selected Answer is invalid.'],
    'select of an archived option' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->select(['small', 'large'], archived: ['large']), 'large', 'The selected Answer is invalid.'],
    'multi-select that is not a list' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->multiSelect(), 'red', 'The Answer field must be an array.'],
    'multi-select with an unknown option' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->multiSelect(), ['red', 'pink'], 'The selected Answer is invalid.'],
    'multi-select over its maximum' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->multiSelect(maxSelections: 1), ['red', 'blue'], 'The Answer field must not have more than 1 items.'],
    'boolean that is not yes or no' => [fn () => CustomField::factory()->forEntity(ServiceJob::ALIAS)->boolean(), 'maybe', 'The Answer field must be true or false.'],
]);

it('reports every invalid field at once, each under its own key', function () {
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->number()->create(['key' => 'mileage']);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->date()->create(['key' => 'mot_due']);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->create(['key' => 'registration']);

    expect(array_keys(saveValuesErrors(ServiceJob::query()->create(['name' => 'Service']), [
        'mileage' => 'lots',
        'mot_due' => 'soon',
        'registration' => 'AB12 CDE',
        'colour' => 'red',
    ])))->toBe(['custom_fields.mileage', 'custom_fields.mot_due', 'custom_fields.colour']);
});

it('keeps a stored option valid after the option is archived', function () {
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->select(['small', 'large'])->create(['key' => 'size']);
    $job = ServiceJob::query()->create(['name' => 'Service']);
    app(SaveCustomFieldValues::class)->handle($job, ['size' => 'large']);
    app(UpdateCustomField::class)->handle(null, $field, new CustomFieldData(ServiceJob::ALIAS, 'size', $field->label, 'select', options: [
        ['value' => 'small', 'label' => 'Small'],
        ['value' => 'large', 'label' => 'Large', 'archived' => true],
    ]));

    app(SaveCustomFieldValues::class)->handle($job, ['size' => 'large']);

    expect($job->fresh()->customField('size'))->toBe('large');
});

it('requires a value for a required field unless one is already stored', function () {
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->required()->create(['key' => 'registration', 'label' => 'Registration']);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->create(['key' => 'notes']);
    $job = ServiceJob::query()->create(['name' => 'Service']);

    expect(saveValuesErrors($job, ['notes' => 'Front left']))->toBe(['custom_fields.registration' => ['The Registration field is required.']])
        ->and(saveValuesErrors($job, ['registration' => '   ']))->toBe(['custom_fields.registration' => ['The Registration field is required.']]);

    app(SaveCustomFieldValues::class)->handle($job, ['registration' => 'AB12 CDE']);
    app(SaveCustomFieldValues::class)->handle($job, ['notes' => 'Front left']);

    expect($job->fresh()->customFields())->toBe(['registration' => 'AB12 CDE', 'notes' => 'Front left']);
});

it('accepts false for a required yes/no field', function () {
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->boolean()->required()->create(['key' => 'warranty']);
    $job = ServiceJob::query()->create(['name' => 'Service']);

    app(SaveCustomFieldValues::class)->handle($job, ['warranty' => false]);

    expect($job->fresh()->customField('warranty'))->toBeFalse();
});

it('ignores values of archived fields', function () {
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->archived()->create(['key' => 'old_reference']);
    $job = ServiceJob::query()->create(['name' => 'Service']);

    expect(app(SaveCustomFieldValues::class)->handle($job, ['old_reference' => 'X1']))->toBe([])
        ->and(DB::table('custom_field_values')->count())->toBe(0);
});

it('deletes the rows of emptied values, and leaves omitted keys alone', function () {
    $text = CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->create(['key' => 'registration']);
    $multi = CustomField::factory()->forEntity(ServiceJob::ALIAS)->multiSelect()->create(['key' => 'colours']);
    $number = CustomField::factory()->forEntity(ServiceJob::ALIAS)->number()->create(['key' => 'mileage']);
    $job = ServiceJob::query()->create(['name' => 'Service']);
    app(SaveCustomFieldValues::class)->handle($job, ['registration' => 'AB12 CDE', 'colours' => ['red'], 'mileage' => 1200]);

    app(SaveCustomFieldValues::class)->handle($job, ['registration' => '', 'colours' => []]);

    expect(storedValueRow($text, $job->id))->toBeNull()
        ->and(DB::table('custom_field_multi_values')->where('field_id', $multi->id)->exists())->toBeFalse()
        ->and(storedValueRow($number, $job->id))->not->toBeNull()
        ->and($job->fresh()->customFields())->toBe(['registration' => null, 'colours' => [], 'mileage' => '1200']);
});

it('records one audit entry with the changed values before and after', function () {
    $admin = adminUser();
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->create(['key' => 'registration', 'position' => 0]);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->number(decimals: 1)->create(['key' => 'mileage', 'position' => 1]);
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->multiSelect()->create(['key' => 'colours', 'position' => 2]);
    $job = ServiceJob::query()->create(['name' => 'Service']);
    app(SaveCustomFieldValues::class)->handle($job, ['registration' => 'AB12 CDE', 'mileage' => '1200']);

    $changed = app(SaveCustomFieldValues::class)->handle($job, [
        'registration' => 'AB12 CDE',
        'mileage' => '1250.5',
        'colours' => ['red'],
    ], $admin);

    expect($changed)->toBe(['mileage', 'colours']);

    expect(AuditLog::query()->latest('id')->first())
        ->event->toBe('testing.service_job.custom_fields_updated')
        ->actor_id->toBe($admin->id)
        ->subject_type->toBe(ServiceJob::ALIAS)
        ->subject_id->toBe($job->id)
        ->diff->toBe([
            'before' => ['mileage' => '1200.0', 'colours' => []],
            'after' => ['mileage' => '1250.5', 'colours' => ['red']],
        ]);
});

it('records nothing when no value changes', function () {
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->number(decimals: 2)->create(['key' => 'mileage']);
    $job = ServiceJob::query()->create(['name' => 'Service']);
    app(SaveCustomFieldValues::class)->handle($job, ['mileage' => '1200']);
    $entries = AuditLog::query()->count();

    expect(app(SaveCustomFieldValues::class)->handle($job, ['mileage' => '1200.00']))->toBe([])
        ->and(AuditLog::query()->count())->toBe($entries);
});

it('keeps the values of records of other entities that share the id', function () {
    $jobField = CustomField::factory()->forEntity(ServiceJob::ALIAS)->text()->create(['key' => 'reference']);
    $siteField = CustomField::factory()->forEntity(Site::ALIAS)->text()->create(['key' => 'reference']);
    $job = ServiceJob::query()->create(['name' => 'Service']);
    $site = Site::query()->create(['name' => 'Depot']);
    expect($job->id)->toBe($site->id);

    app(SaveCustomFieldValues::class)->handle($job, ['reference' => 'JOB-1']);
    app(SaveCustomFieldValues::class)->handle($site, ['reference' => 'SITE-1']);
    app(SaveCustomFieldValues::class)->handle($job, ['reference' => null]);

    expect(storedValueRow($jobField, $job->id))->toBeNull()
        ->and(storedValueRow($siteField, $site->id)['value_string'])->toBe('SITE-1')
        ->and($site->fresh()->customField('reference'))->toBe('SITE-1');
});

it('finds stored dates with plain Y-m-d comparisons through the typed index', function () {
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->date()->create(['key' => 'mot_due']);
    $march = ServiceJob::query()->create(['name' => 'March']);
    $june = ServiceJob::query()->create(['name' => 'June']);
    app(SaveCustomFieldValues::class)->handle($march, ['mot_due' => '2026-03-09']);
    app(SaveCustomFieldValues::class)->handle($june, ['mot_due' => '2026-06-01']);

    $query = fn () => DB::table('custom_field_values')->where('field_id', $field->id);

    expect($query()->where('value_date', '2026-03-09')->pluck('entity_id')->all())->toBe([$march->id])
        ->and($query()->where('value_date', '>', '2026-03-09')->pluck('entity_id')->all())->toBe([$june->id]);
});

it('refuses a type whose stored value does not fit its storage', function () {
    app(CustomFieldTypeRegistry::class)->register(new class extends TextType
    {
        public function key(): string
        {
            return 'ext_testing_broken';
        }

        public function toStorage(mixed $value, CustomField $field): ?string
        {
            return str_repeat('x', 300);
        }
    });
    CustomField::factory()->forEntity(ServiceJob::ALIAS)->create(['key' => 'broken', 'type' => 'ext_testing_broken']);

    expect(fn () => app(SaveCustomFieldValues::class)->handle(ServiceJob::query()->create(['name' => 'Service']), ['broken' => 'x']))
        ->toThrow(LogicException::class, 'Custom field type [ext_testing_broken] returned a value its string storage cannot hold.');

    expect(DB::table('custom_field_values')->count())->toBe(0);
});

it('refuses a record that is not saved yet', function () {
    expect(fn () => app(SaveCustomFieldValues::class)->handle(new ServiceJob(['name' => 'Unsaved']), []))
        ->toThrow(LogicException::class, 'Save the record before its custom field values.');
});

it('rounds stored numbers half up when the field\'s decimals are lowered', function (int $before, string $stored, int $after, string $read) {
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->number(decimals: $before)->create(['key' => 'price']);
    $job = ServiceJob::query()->create(['name' => 'Service']);
    app(SaveCustomFieldValues::class)->handle($job, ['price' => $stored]);

    app(UpdateCustomField::class)->handle(null, $field, new CustomFieldData(ServiceJob::ALIAS, 'price', $field->label, 'number', config: ['decimals' => $after]));

    expect($job->fresh()->customField('price'))->toBe($read);
})->with([
    'up to a whole number' => [2, '7.99', 0, '8'],
    'down to a whole number' => [2, '7.49', 0, '7'],
    'exactly half' => [1, '2.5', 0, '3'],
    'a negative half' => [3, '-2.345', 2, '-2.35'],
    'carrying into a new digit' => [2, '99.95', 1, '100.0'],
    'a negative value rounding to zero' => [3, '-0.004', 2, '0.00'],
]);

it('formats a stored number with the same rounding as it reads', function () {
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->number(decimals: 0)->make();

    expect($field->fieldType()->format('2.5', $field, app(Settings::class)->get(RegionalSettings::class)))->toBe('3');
});

it('reports an option added by a concurrent save under the field key', function () {
    $field = CustomField::factory()->forEntity(ServiceJob::ALIAS)->multiSelect()->create(['key' => 'colours', 'label' => 'Colours']);
    $job = ServiceJob::query()->create(['name' => 'Respray']);
    $raced = false;

    DB::connection()->beforeExecuting(function (string $query) use (&$raced, $field, $job): void {
        if ($raced || ! str_starts_with($query, 'insert into "custom_field_multi_values"')) {
            return;
        }

        $raced = true;
        DB::table('custom_field_multi_values')->insert(['field_id' => $field->id, 'entity_id' => $job->id, 'value' => 'red']);
    });

    expect(saveValuesErrors($job, ['colours' => ['red']]))
        ->toBe(['custom_fields.colours' => ['The Colours field was changed by someone else at the same time. Reload and try again.']])
        ->and(AuditLog::query()->exists())->toBeFalse();
});
