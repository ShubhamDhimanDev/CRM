<?php

use App\Modules\Activities\Models\Activity;
use App\Modules\Catalogue\CatalogueModule;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Leads\Access\LeadsOfErasedContact;
use App\Modules\Leads\Data\FieldTargets;
use App\Modules\Leads\Data\FormOptions;
use App\Modules\Leads\Models\LeadProduct;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\ModuleSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Models\CustomField;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['locale' => 'en_AU', 'currency' => 'AUD']);
    Pipeline::factory()->default()->withStages()->create();
    CustomField::factory()->create(['entity' => CatalogueItem::ALIAS, 'key' => 'size', 'label' => 'Size', 'type' => 'text']);
    CustomField::factory()->create(['entity' => CatalogueItem::ALIAS, 'key' => 'brand', 'label' => 'Brand', 'type' => 'text']);
    CustomField::factory()->create(['entity' => Deal::ALIAS, 'key' => 'size', 'label' => 'Size', 'type' => 'text']);

    $this->product = function (string $name, string $size, string $brand, array $attributes = []): CatalogueItem {
        $item = CatalogueItem::factory()->create(['name' => $name, ...$attributes]);
        $item->saveCustomFields(['size' => $size, 'brand' => $brand]);

        return $item;
    };
    $this->useFinder = fn (array $finder = [], array $options = []) => $this->source->update(['options' => ['finder' => ['fields' => ['size', 'brand'], 'prices' => false, ...$finder], ...$options]]);
    $this->source = LeadSource::factory()->create();
    ($this->useFinder)();

    $this->alpine = ($this->product)('Alpine Grip', '205/55R16', 'Acme', ['sell_price' => '120.0000', 'cost_price' => '61.2300', 'sku' => 'SECRET-1', 'stock_quantity' => '7']);
    $this->city = ($this->product)('City Glide', '205/55R16', 'Borealis');
    $this->track = ($this->product)('Track Max', '225/40R18', 'Acme');

    $this->switchCatalogueOff = fn () => storeSettings(ModuleSettings::class, ['states' => [CatalogueModule::key() => false]]);
    $this->find = fn (array $query, array $headers = []) => $this->getJson(route('leads.capture.products', [$this->source->public_key, ...$query]), $headers);
    $this->send = fn (array $fields) => $this->post(route('leads.capture.store', $this->source->public_key), ['name' => 'Ada', 'email' => 'ada@example.com', ...$fields], ['Accept' => 'application/json'])->assertAccepted();
});

test('visitors find products by details and text, and see what they can still choose', function () {
    ($this->find)([FormOptions::SEARCH_FIELD => ['size' => '205/55R16']])
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', '*')
        ->assertExactJson([
            'total' => 2,
            'products' => [
                ['id' => $this->alpine->id, 'name' => 'Alpine Grip', 'details' => '205/55R16 · Acme', 'price' => null],
                ['id' => $this->city->id, 'name' => 'City Glide', 'details' => '205/55R16 · Borealis', 'price' => null],
            ],
            'choices' => [
                'size' => [['value' => '205/55R16', 'label' => '205/55R16'], ['value' => '225/40R18', 'label' => '225/40R18']],
                'brand' => [['value' => 'Acme', 'label' => 'Acme'], ['value' => 'Borealis', 'label' => 'Borealis']],
            ],
        ]);

    ($this->find)([FormOptions::SEARCH_FIELD => ['size' => '225/40R18']])->assertJsonPath('choices.brand', [['value' => 'Acme', 'label' => 'Acme']]);
    ($this->find)([FormOptions::WORDS_FIELD => 'secret'])->assertJsonPath('total', 1)->assertJsonPath('products.0.id', $this->alpine->id);
    ($this->find)([FormOptions::SEARCH_FIELD => ['size' => '1/1R1']])->assertJsonPath('total', 0);
});

test('only offered products show, and nothing internal about them', function () {
    ($this->useFinder)(['prices' => true]);
    ($this->product)('Switched off', '205/55R16', 'Acme', ['is_active' => false]);
    ($this->product)('Archived', '205/55R16', 'Acme', ['archived_at' => now()]);
    CatalogueItem::factory()->service()->create(['name' => 'Alpine fitting'])->saveCustomFields(['size' => '205/55R16']);

    $response = ($this->find)([FormOptions::SEARCH_FIELD => ['size' => '205/55R16', 'brand' => 'Acme']])->assertJsonPath('total', 1);

    expect($response->json('products.0.price'))->toContain('$120.00')->toContain('+ Tax')
        ->and($response->getContent())->not->toContain('61.23')->not->toContain('SECRET-1');
});

test('the finder answers only for its own form and websites', function (Closure $change, int $status, array $headers = []) {
    $change($this);

    ($this->find)([], $headers)->assertStatus($status);
})->with([
    'a form without a finder' => [fn ($test) => $test->source->update(['options' => []]), 404],
    'a form that is off' => [fn ($test) => $test->source->update(['is_active' => false]), 404],
    'the catalogue switched off' => [fn ($test) => ($test->switchCatalogueOff)(), 404],
    'another website' => [fn ($test) => ($test->useFinder)([], ['allowed_origins' => ['https://shop.example']]), 403, ['Origin' => 'https://evil.example']],
]);

test('strange input finds nothing or everything, but never fails', function (array $query) {
    ($this->find)($query)->assertOk();
})->with([
    'nested' => [[FormOptions::SEARCH_FIELD => ['size' => ['a' => ['b' => 'c']]]]],
    'too long' => [[FormOptions::SEARCH_FIELD => ['size' => str_repeat('x', 300)], FormOptions::WORDS_FIELD => str_repeat('y', 300)]],
    'wildcards' => [[FormOptions::WORDS_FIELD => '%%__']],
    'another field' => [[FormOptions::SEARCH_FIELD => ['cost_price' => '1']]],
    'no field at all' => [[FormOptions::SEARCH_FIELD => 'x']],
]);

test('the lead says what the visitor chose and looked for', function () {
    ($this->send)([
        'message' => 'Two please',
        FormOptions::SEARCH_FIELD => ['size' => '205/55R16'],
        FormOptions::WORDS_FIELD => 'grip',
        FormOptions::PRODUCTS_FIELD => [(string) $this->alpine->id, (string) $this->city->id],
    ]);

    $deal = Deal::query()->sole();
    expect(LeadProduct::query()->where('deal_id', $deal->id)->orderBy('id')->pluck('name')->all())->toBe(['Alpine Grip', 'City Glide'])
        ->and($deal->customField('size'))->toBe('205/55R16')
        ->and(Activity::query()->where('type', 'leads.captured')->sole()->body)
        ->toBe("Two please\n\nLooked for: Size: 205/55R16, grip\n\nProducts: Alpine Grip, City Glide");
});

test('an answer of the form itself counts before the finder', function () {
    $this->source->update(['field_map' => [...$this->source->field_map, 'my_size' => 'cf.size']]);

    ($this->send)(['my_size' => '195/65R15', FormOptions::SEARCH_FIELD => ['size' => '205/55R16']]);

    expect(Deal::query()->sole()->customField('size'))->toBe('195/65R15');
});

test('products that are not offered or made up are left out', function () {
    $this->city->update(['is_active' => false]);

    ($this->send)([FormOptions::PRODUCTS_FIELD => [(string) $this->city->id, '999999', 'x', '-1', (string) $this->alpine->id, (string) $this->alpine->id]]);

    expect(LeadProduct::query()->sole()->catalogue_item_id)->toBe($this->alpine->id);
});

test('a form without a finder ignores its fields', function () {
    $this->source->update(['options' => []]);

    ($this->send)([FormOptions::PRODUCTS_FIELD => [(string) $this->alpine->id], FormOptions::SEARCH_FIELD => ['size' => '205/55R16']]);

    expect(LeadProduct::query()->count())->toBe(0)->and(Deal::query()->sole()->customField('size'))->toBeNull();
});

test('a later enquiry adds its products to the open deal once', function () {
    ($this->send)([FormOptions::PRODUCTS_FIELD => [(string) $this->alpine->id]]);
    ($this->send)([FormOptions::PRODUCTS_FIELD => [(string) $this->alpine->id, (string) $this->track->id]]);

    expect(Deal::query()->count())->toBe(1)
        ->and(LeadProduct::query()->orderBy('id')->pluck('name')->all())->toBe(['Alpine Grip', 'Track Max'])
        ->and(Activity::query()->where('type', 'leads.resubmitted')->sole()->body)->toBe('Products: Alpine Grip, Track Max');
});

test('the finder of a website itself names products by SKU or name', function () {
    $this->source->update(['options' => [], 'field_map' => [...$this->source->field_map, 'tyre' => FieldTargets::PRODUCT]]);

    ($this->send)(['tyre' => ['secret-1', 'City Glide', 'Imported Special']]);

    expect(LeadProduct::query()->orderBy('id')->get()->map(fn (LeadProduct $product): array => [$product->catalogue_item_id, $product->name])->all())
        ->toBe([[$this->alpine->id, 'Alpine Grip'], [$this->city->id, 'City Glide'], [null, 'Imported Special']]);
});

test('without the catalogue the form works on and keeps the names a website sends', function () {
    $this->source->update(['field_map' => [...$this->source->field_map, 'tyre' => FieldTargets::PRODUCT]]);
    ($this->switchCatalogueOff)();

    $this->get(route('leads.capture.embed', $this->source->public_key))->assertOk()->assertSee('"finder":null', false);
    ($this->send)(['tyre' => 'City Glide', FormOptions::PRODUCTS_FIELD => [(string) $this->alpine->id]]);

    expect(LeadProduct::query()->sole())->catalogue_item_id->toBeNull()->name->toBe('City Glide');
});

test('the script of the website gets the finder with its choices', function () {
    $this->get(route('leads.capture.embed', $this->source->public_key))
        ->assertOk()
        ->assertSee('"key":"brand","label":"Brand","options":[{"value":"Acme","label":"Acme"},{"value":"Borealis","label":"Borealis"}]', false);
});

test('what was chosen in a form that was not finished is kept with it', function () {
    ($this->useFinder)([], ['keep_unfinished' => true]);

    $this->post(route('leads.capture.unfinished', $this->source->public_key), [
        'email' => 'ada@example.com', FormOptions::DRAFT_FIELD => str_repeat('ab', 16), FormOptions::CONSENT_FIELD => '1',
        FormOptions::PRODUCTS_FIELD => [(string) $this->alpine->id], FormOptions::SEARCH_FIELD => ['size' => '205/55R16'],
    ])->assertNoContent();

    expect(LeadSubmission::query()->sole()->payload)->toEqual(['email' => 'ada@example.com', 'crm_products' => [(string) $this->alpine->id], 'crm_search.size' => '205/55R16']);
});

test('the deal page shows the products, with price and stock only to who may see the catalogue', function (string $role, bool $seesItem) {
    $deal = Deal::factory()->create();
    LeadProduct::factory()->for($deal)->for($this->alpine, 'item')->create(['name' => 'Alpine Grip']);
    LeadProduct::factory()->for($deal)->unknown('Imported Special')->create();
    $user = $role === 'admin' ? adminUser() : userWithPermissions(['pipelines.deal.view.all']);

    $this->actingAs($user)->get(route('deals.show', $deal))->assertOk()->assertInertia(function (AssertableInertia $page) use ($seesItem): void {
        $products = collect($page->toArray()['props']['panels'])->firstWhere('key', 'leads.products')['props']['products'];

        expect(array_column($products, 'name'))->toBe(['Alpine Grip', 'Imported Special'])
            ->and(array_column($products, 'isKnown'))->toBe([true, false])
            ->and($products[0]['item']['sku'] ?? null)->toBe($seesItem ? 'SECRET-1' : null);
    });
})->with([['admin', true], ['someone without the catalogue', false]]);

test('an admin sets the finder up', function () {
    $values = [
        'name' => 'Shop', 'pipeline_id' => null, 'default_tags' => [], 'captcha' => false, 'keep_unfinished' => false,
        'fields' => [['name' => 'email', 'target' => 'contact.email', 'label' => null, 'required' => true]],
        'finder' => true, 'finder_fields' => ['brand', 'size'], 'finder_prices' => true,
    ];
    $this->actingAs(adminUser());

    $this->put(route('leads.sources.update', $this->source), $values)->assertSessionHasNoErrors();
    expect($this->source->refresh()->options['finder'])->toEqual(['fields' => ['brand', 'size'], 'prices' => true]);

    $this->put(route('leads.sources.update', $this->source), [...$values, 'finder_fields' => ['cost_price']])->assertSessionHasErrors('finder_fields');
    $this->put(route('leads.sources.update', $this->source), [...$values, 'finder' => false])->assertSessionHasNoErrors();
    expect($this->source->refresh()->options)->not->toHaveKey('finder');
});

test('the finder cannot be switched on without the catalogue', function () {
    $this->source->update(['options' => []]);
    ($this->switchCatalogueOff)();

    $this->actingAs(adminUser())->put(route('leads.sources.update', $this->source), [
        'name' => 'Shop', 'pipeline_id' => null, 'default_tags' => [], 'captcha' => false, 'keep_unfinished' => false,
        'fields' => [['name' => 'email', 'target' => 'contact.email', 'label' => null, 'required' => true]],
        'finder' => true, 'finder_fields' => [], 'finder_prices' => false,
    ])->assertSessionHasErrors('finder');
});

test('erasing a customer deletes the products they typed themselves', function () {
    $contact = Contact::factory()->create();
    $deal = Deal::factory()->for($contact)->create();
    LeadProduct::factory()->for($deal)->for($this->alpine, 'item')->create();
    LeadProduct::factory()->for($deal)->unknown('Call Ada on 0400 000 000')->create();

    app(LeadsOfErasedContact::class)->erase($contact);

    expect(LeadProduct::query()->sole()->catalogue_item_id)->toBe($this->alpine->id);
});
