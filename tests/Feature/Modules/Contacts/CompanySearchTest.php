<?php

use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Contacts\Models\Contact;
use Tests\Feature\Modules\Platform\Fixtures\CommittedData;

// The full-text search of MariaDB only finds what is committed.
beforeEach(function () {
    CommittedData::begin();
    $this->office = salesOffice();
});

afterEach(fn () => CommittedData::end());

test('the search finds a company and its contacts by a vehicle or the name', function (string $search, bool $findsContact) {
    $company = Company::factory()->ownedBy($this->office['agent'], $this->office['sales'])->create(['name' => 'Zebra Couriers']);
    CompanyAsset::factory()->for($company)->create(['identifier' => 'QXZ987']);
    $contact = Contact::factory()->ownedBy($this->office['agent'], $this->office['sales'])->create(['company_id' => $company->id]);

    $found = fn (string $user) => collect($this->actingAs($this->office[$user])->getJson(route('platform.search', ['term' => $search]))->assertOk()->json('groups'))
        ->mapWithKeys(fn (array $group): array => [$group['key'] => array_column($group['results'], 'id')])->filter()->all();

    expect($found('agent'))->toHaveKey(Company::ALIAS, [$company->id]);
    expect(($found('agent')[Contact::ALIAS] ?? []) === [$contact->id])->toBe($findsContact)
        ->and($found('outsider'))->toBe([]);
})->with([
    'a vehicle' => ['QXZ987', false],
    'the name' => ['Zebra', true],
]);
