<?php

use App\Modules\Platform\Actions\CreateCustomField;
use App\Modules\Platform\Contracts\CustomFieldType;
use App\Modules\Platform\Contracts\CustomFieldTypeRegistry;
use App\Modules\Platform\Contracts\CustomFieldTypes\TextType;
use App\Modules\Platform\Data\CustomFieldData;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;

beforeEach(fn () => CustomFieldFixtures::setUp());

afterEach(fn () => CustomFieldFixtures::tearDown());

/**
 * An extension type: a website address stored as text and shown as a link.
 */
function websiteFieldType(string $key = 'ext_testing_website', string $input = 'text', string $display = 'link'): CustomFieldType
{
    return new class($key, $input, $display) extends TextType
    {
        public function __construct(private string $typeKey, private string $inputComponent, private string $displayComponent) {}

        public function key(): string
        {
            return $this->typeKey;
        }

        public function label(): string
        {
            return 'Website';
        }

        public function valueRules(CustomField $field, mixed $currentValue = null): array
        {
            return ['string', 'max:255', 'url:https'];
        }

        public function input(): string
        {
            return $this->inputComponent;
        }

        public function display(): string
        {
            return $this->displayComponent;
        }
    };
}

it('registers the six core types on their storages and components', function () {
    $types = app(CustomFieldTypeRegistry::class)->all();

    expect(array_map(fn (CustomFieldType $type): array => [$type->storage(), $type->input(), $type->display()], $types))->toBe([
        'text' => [CustomFieldStorage::String, 'text', 'text'],
        'number' => [CustomFieldStorage::Number, 'number', 'number'],
        'date' => [CustomFieldStorage::Date, 'date', 'date'],
        'select' => [CustomFieldStorage::String, 'select', 'badge'],
        'multi_select' => [CustomFieldStorage::Multi, 'multi-select', 'badges'],
        'boolean' => [CustomFieldStorage::Boolean, 'checkbox', 'yes-no'],
    ]);
});

it('lets an extension add a type that admins can use and that validates its own values', function () {
    app(CustomFieldTypeRegistry::class)->register(websiteFieldType());

    app(CreateCustomField::class)->handle(null, new CustomFieldData(ServiceJob::ALIAS, 'website', 'Website', 'ext_testing_website'));
    $job = ServiceJob::query()->create(['name' => 'Service']);

    $job->saveCustomFields(['website' => 'https://example.test/garage']);

    expect($job->customField('website'))->toBe('https://example.test/garage')
        ->and(fn () => $job->saveCustomFields(['website' => 'not a link']))->toThrow(ValidationException::class);
});

it('refuses a malformed or duplicate type', function (Closure $type, string $message) {
    expect(fn () => app(CustomFieldTypeRegistry::class)->register($type()))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a taken key' => [fn () => websiteFieldType('text'), 'Custom field type [text] is already registered.'],
    'a key with a dash' => [fn () => websiteFieldType('web-site'), 'Custom field type key [web-site] must be lower-case snake_case of at most 30 characters.'],
    'a key longer than 30' => [fn () => websiteFieldType(str_repeat('a', 31)), 'must be lower-case snake_case of at most 30 characters.'],
    'an unknown input component' => [fn () => websiteFieldType(input: 'url-picker'), 'uses the unknown input component [url-picker]'],
    'an unknown display component' => [fn () => websiteFieldType(display: 'iframe'), 'uses the unknown display component [iframe]'],
]);
