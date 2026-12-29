<?php

use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\AuditLog;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['locale' => 'en_AU', 'currency' => 'AUD']);
    $this->office = salesOffice();
    $company = fn (string $owner, string $team): Company => Company::factory()->ownedBy($this->office[$owner], $this->office[$team])->create(['name' => "Company of {$owner}"]);

    $this->companies = [
        'agent' => $company('agent', 'sales'),
        'colleague' => $company('colleague', 'sales'),
        'outsider' => $company('outsider', 'service'),
    ];
});

test('the list and the pages of companies show a role only its companies', function (string $viewer, array $visible) {
    $expected = collect($visible)->map(fn (string $key): int => $this->companies[$key]->id)->sort()->values()->all();

    $this->actingAs($this->office[$viewer])->get(route('companies.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('rows.data', fn ($rows): bool => collect($rows)->pluck('id')->sort()->values()->all() === $expected));

    foreach ($this->companies as $key => $company) {
        $this->get(route('companies.show', $company))->assertStatus(in_array($key, $visible, true) ? 200 : 403);
    }
})->with([
    'an admin sees all' => ['admin', ['agent', 'colleague', 'outsider']],
    'a manager sees the team' => ['manager', ['agent', 'colleague']],
    'an agent sees their own' => ['agent', ['agent']],
    'accounts sees all' => ['accounts', ['agent', 'colleague', 'outsider']],
    'a field technician sees their own' => ['technician', []],
]);

test('whoever sees a contact sees its company, but not its other contacts', function () {
    $company = $this->companies['outsider'];
    $mine = Contact::factory()->ownedBy($this->office['agent'], $this->office['sales'])->create(['company_id' => $company->id]);
    Contact::factory()->ownedBy($this->office['outsider'], $this->office['service'])->create(['company_id' => $company->id]);

    $this->actingAs($this->office['agent'])->get(route('companies.show', $company))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('contacts.rows', 1)
            ->where('contacts.rows.0.id', $mine->id)
            ->where('contacts.total', 1)
            ->where('can', ['update' => false, 'delete' => false, 'setTerms' => false]));
});

test('nobody changes a company outside their access', function (string $user, string $company) {
    $company = $this->companies[$company];
    $asset = CompanyAsset::factory()->for($company)->create();
    $before = $company->refresh()->getAttributes();

    $this->actingAs($this->office[$user]);
    $this->put(route('companies.update', $company), ['name' => 'Changed'])->assertForbidden();
    $this->delete(route('companies.destroy', $company))->assertForbidden();
    $this->post(route('companies.assets.store', $company), ['identifier' => 'NEW1'])->assertForbidden();
    $this->put(route('companies.assets.update', [$company, $asset]), ['identifier' => 'NEW1'])->assertForbidden();
    $this->post(route('companies.assets.archive', [$company, $asset]))->assertForbidden();

    expect($company->refresh()->getAttributes())->toEqual($before)
        ->and($company->assets()->sole()->is($asset))->toBeTrue()
        ->and($asset->refresh()->archived_at)->toBeNull();
})->with([
    'an agent and a colleague' => ['agent', 'colleague'],
    'a manager and another team' => ['manager', 'outsider'],
]);

test('a company is added by its owner, changed and named in the audit log', function () {
    $agent = $this->office['agent'];
    $details = ['name' => ' Dummy Fleet ', 'business_number' => '12 345', 'country_code' => 'au', 'tags' => ['Fleet']];

    $this->actingAs($agent)->post(route('companies.store'), $details)->assertSessionHasNoErrors();
    $company = Company::query()->where('name', 'Dummy Fleet')->sole();

    expect($company)->owner_id->toBe($agent->id)->team_id->toBe($this->office['sales']->id)->country_code->toBe('AU')
        ->and($company->tags->pluck('name')->all())->toBe(['Fleet']);

    $this->put(route('companies.update', $company), ['name' => 'Dummy Fleet 2'])->assertSessionHasNoErrors();

    expect($company->refresh())->name->toBe('Dummy Fleet 2')->business_number->toBeNull()
        ->and(AuditLog::query()->where('subject_type', Company::ALIAS)->where('subject_id', $company->id)->count())->toBeGreaterThan(1);
});

test('the terms belong to those who look after the money', function (string $user, int $status) {
    $company = $this->companies['agent'];
    $terms = ['payment_due_days' => 45, 'credit_limit' => '5000', 'is_on_hold' => true, 'hold_reason' => 'Late payer'];

    $this->actingAs($this->office[$user])->put(route('companies.terms', $company), $terms)->assertStatus($status);

    expect($company->refresh())->payment_due_days->toBe($status === 302 ? 45 : null)->is_on_hold->toBe($status === 302)
        ->and($company->credit_limit?->storageValue())->toBe($status === 302 ? '5000.0000' : null);
})->with([
    'an admin' => ['admin', 302],
    'accounts' => ['accounts', 302],
    'a manager' => ['manager', 403],
    'the agent who owns it' => ['agent', 403],
]);

test('saving the details does not touch the terms', function () {
    $company = $this->companies['agent'];
    $company->update(['payment_due_days' => 45, 'is_on_hold' => true]);

    $this->actingAs($this->office['agent'])->put(route('companies.update', $company), ['name' => 'Same', 'payment_due_days' => null, 'is_on_hold' => false])->assertSessionHasNoErrors();

    expect($company->refresh())->name->toBe('Same')->payment_due_days->toBe(45)->is_on_hold->toBeTrue();
});

test('terms that make no sense are refused', function (array $change, string $field) {
    $company = $this->companies['agent'];

    $this->actingAs($this->office['admin'])
        ->put(route('companies.terms', $company), ['payment_due_days' => null, 'credit_limit' => null, 'is_on_hold' => false, ...$change])
        ->assertSessionHasErrors($field);
})->with([
    'a negative limit' => [['credit_limit' => '-1'], 'credit_limit'],
    'words as a limit' => [['credit_limit' => 'a lot'], 'credit_limit'],
    'negative days' => [['payment_due_days' => -1], 'payment_due_days'],
]);

test('leaving a term out is refused instead of lifting the limit', function () {
    $company = $this->companies['agent'];
    $company->update(['credit_limit' => '100']);

    $this->actingAs($this->office['admin'])->put(route('companies.terms', $company), ['is_on_hold' => false])->assertSessionHasErrors(['credit_limit', 'payment_due_days']);

    expect($company->refresh()->credit_limit?->storageValue())->toBe('100.0000');
});

test('a company has each asset once, whatever the letter case, and another company may have it too', function () {
    $this->actingAs($this->office['admin']);
    ['agent' => $company, 'colleague' => $other] = $this->companies;
    $this->post(route('companies.assets.store', $company), ['identifier' => 'ABC123'])->assertSessionHasNoErrors();

    $this->post(route('companies.assets.store', $company), ['identifier' => 'abc123'])->assertSessionHasErrors('identifier');
    $this->post(route('companies.assets.store', $other), ['identifier' => 'ABC123'])->assertSessionHasNoErrors();
    $asset = $company->assets()->sole();
    $this->put(route('companies.assets.update', [$company, $asset]), ['identifier' => 'abc123', 'name' => 'Van'])->assertSessionHasNoErrors();
    $this->put(route('companies.assets.update', [$other, $asset]), ['identifier' => 'XYZ'])->assertNotFound();

    expect($asset->refresh())->identifier->toBe('abc123')->name->toBe('Van');
});

test('a contact joins a company, moves to another and leaves', function () {
    $this->actingAs($this->office['agent']);
    $contact = Contact::factory()->ownedBy($this->office['agent'], $this->office['sales'])->create();
    ['agent' => $company, 'colleague' => $other] = $this->companies;

    $this->post(route('companies.contacts.store', $company), ['contact_id' => $contact->id])->assertSessionHasNoErrors();
    expect($contact->refresh()->company_id)->toBe($company->id);

    $this->post(route('companies.contacts.store', $other), ['contact_id' => $contact->id])->assertForbidden();
    $this->delete(route('companies.contacts.destroy', [$other, $contact]))->assertNotFound();
    $this->delete(route('companies.contacts.destroy', [$company, $contact]))->assertRedirect(route('companies.show', $company));

    expect($contact->refresh()->company_id)->toBeNull();
});

test('somebody else\'s contact cannot be added, nor somebody else\'s company chosen', function () {
    $this->actingAs($this->office['agent']);
    $theirs = Contact::factory()->ownedBy($this->office['outsider'], $this->office['service'])->create();
    $mine = Contact::factory()->ownedBy($this->office['agent'], $this->office['sales'])->create();

    $this->post(route('companies.contacts.store', $this->companies['agent']), ['contact_id' => $theirs->id])->assertSessionHasErrors('contact_id');
    $this->put(route('contacts.update', $mine), ['first_name' => 'Ada', 'company_id' => $this->companies['outsider']->id])->assertSessionHasErrors('company_id');

    expect($theirs->refresh()->company_id)->toBeNull()
        ->and($mine->refresh()->company_id)->toBeNull()
        ->and($mine->first_name)->not->toBe('Ada');
});

test('a contact form without a company keeps the one the contact has', function () {
    $contact = Contact::factory()->create(['company_id' => $this->companies['agent']->id]);

    $this->actingAs($this->office['admin'])->put(route('contacts.update', $contact), ['first_name' => 'Ada'])->assertSessionHasNoErrors();
    expect($contact->refresh()->company_id)->toBe($this->companies['agent']->id);

    $this->put(route('contacts.update', $contact), ['first_name' => 'Ada', 'company_id' => null])->assertSessionHasNoErrors();
    expect($contact->refresh()->company_id)->toBeNull();
});

test('a company with contacts is not deleted, one without is', function () {
    $company = $this->companies['agent'];
    $contact = Contact::factory()->create(['company_id' => $company->id]);

    $this->actingAs($this->office['admin'])->delete(route('companies.destroy', $company))->assertSessionHasErrors('company');
    $this->assertNotSoftDeleted($company);

    $contact->update(['company_id' => null]);
    $this->delete(route('companies.destroy', $company))->assertRedirect(route('companies.index'));
    $this->assertSoftDeleted($company);
});

test('merging keeps a company, and erasing a contact takes it out', function () {
    $this->actingAs($this->office['admin']);
    $kept = Contact::factory()->create();
    $merged = Contact::factory()->create(['company_id' => $this->companies['agent']->id]);

    $this->post(route('contacts.merge', $kept), ['contact' => $merged->id])->assertSessionHasNoErrors();
    expect($kept->refresh()->company_id)->toBe($this->companies['agent']->id);

    $this->withSession(['auth.password_confirmed_at' => now()->unix()])->delete(route('contacts.erase', $kept), ['name' => $kept->display_name])->assertSessionHasNoErrors();
    expect(Contact::withTrashed()->findOrFail($kept->id)->company_id)->toBeNull();
});

test('a deal is about vehicles of its own company that are in use', function () {
    $company = $this->companies['agent'];
    $contact = Contact::factory()->ownedBy($this->office['agent'], $this->office['sales'])->create(['company_id' => $company->id]);
    $deal = Deal::factory()->for($contact)->ownedBy($this->office['agent'], $this->office['sales'])->create();
    [$first, $second] = CompanyAsset::factory()->count(2)->for($company)->create();
    $archived = CompanyAsset::factory()->for($company)->archived()->create();
    $foreign = CompanyAsset::factory()->for($this->companies['outsider'])->create();
    $this->actingAs($this->office['agent']);

    foreach ([$archived, $foreign] as $refused) {
        $this->put(route('deals.assets', $deal), ['asset_ids' => [$first->id, $refused->id]])->assertSessionHasErrors('asset_ids');
    }

    expect($deal->assets()->count())->toBe(0);

    $this->put(route('deals.assets', $deal), ['asset_ids' => [$first->id, $second->id]])->assertSessionHasNoErrors();
    $first->update(['archived_at' => now()]);
    $this->put(route('deals.assets', $deal), ['asset_ids' => [$first->id]])->assertSessionHasNoErrors();

    expect($deal->assets()->pluck('company_assets.id')->all())->toBe([$first->id])
        ->and(AuditLog::query()->where('event', 'pipelines.deal.assets_changed')->count())->toBe(2);

    $this->actingAs($this->office['outsider'])->put(route('deals.assets', $deal), ['asset_ids' => []])->assertForbidden();
});

test('the deal page shows the company, its hold and the vehicles to choose from', function () {
    $company = $this->companies['agent'];
    $company->update(['is_on_hold' => true, 'hold_reason' => 'Late payer']);
    $asset = CompanyAsset::factory()->for($company)->create();
    $deal = Deal::factory()->for(Contact::factory()->create(['company_id' => $company->id]))->ownedBy($this->office['agent'], $this->office['sales'])->create();

    $this->actingAs($this->office['agent'])->get(route('deals.show', $deal))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('panels', function ($panels) use ($company, $asset): bool {
            $panel = collect($panels)->firstWhere('component', 'pipelines/deal-company');

            return $panel['props']['company']['name'] === $company->name
                && $panel['props']['company']['holdReason'] === 'Late payer'
                && array_column($panel['props']['choices'], 'id') === [$asset->id];
        }));
});
