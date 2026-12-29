<?php

use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Data\RecordType;
use App\Modules\Platform\Models\Role;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\Site;

beforeEach(fn () => CustomFieldFixtures::setUp());

afterEach(fn () => CustomFieldFixtures::tearDown());

it('lists the record types that take custom fields', function () {
    $registry = app(RecordTypeRegistry::class);

    expect(array_keys($registry->withCustomFields()))->toBe([Contact::ALIAS, Company::ALIAS, CompanyAsset::ALIAS, CatalogueItem::ALIAS, Deal::ALIAS, ServiceJob::ALIAS, Site::ALIAS])
        ->and($registry->supportsCustomFields(CustomFieldFixtures::NOTE_ALIAS))->toBeFalse()
        ->and($registry->supportsCustomFields('testing.unknown'))->toBeFalse()
        ->and($registry->get(ServiceJob::ALIAS)?->tags)->toBeTrue()
        ->and($registry->supportsTags(ServiceJob::ALIAS))->toBeTrue()
        ->and($registry->supportsTags(Site::ALIAS))->toBeFalse();
});

it('refuses a malformed or duplicate record type', function (RecordType $type, string $message) {
    expect(fn () => app(RecordTypeRegistry::class)->register($type))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a taken alias' => [new RecordType(ServiceJob::ALIAS, 'Job', 'Jobs', ServiceJob::class), 'Record type [testing.service_job] is already registered.'],
    'an alias without a module key' => [new RecordType('vehicle', 'Vehicle', 'Vehicles', ServiceJob::class), 'must be `<module-key>.<model>`'],
    'an upper-case alias' => [new RecordType('fleet.Vehicle', 'Vehicle', 'Vehicles', ServiceJob::class), 'must be `<module-key>.<model>`'],
    'no label' => [new RecordType('fleet.vehicle', ' ', 'Vehicles', ServiceJob::class), 'needs a label and a plural label'],
    'a class that is not a model' => [new RecordType('fleet.vehicle', 'Vehicle', 'Vehicles', RecordType::class), 'must name an Eloquent model'],
    'custom fields on a model without the trait' => [new RecordType('fleet.vehicle', 'Vehicle', 'Vehicles', Role::class, customFields: true), 'must use App\Modules\Platform\Contracts\Concerns\HasCustomFields'],
    'tags on a model without the trait' => [new RecordType('fleet.vehicle', 'Vehicle', 'Vehicles', Site::class, tags: true), 'must use App\Modules\Platform\Contracts\Concerns\HasTags'],
]);

it('accepts an extension record type', function () {
    app(RecordTypeRegistry::class)->register(new RecordType('ext-acme.vehicle', 'Vehicle', 'Vehicles', ServiceJob::class, customFields: true));

    expect(app(RecordTypeRegistry::class)->supportsCustomFields('ext-acme.vehicle'))->toBeTrue();
});
