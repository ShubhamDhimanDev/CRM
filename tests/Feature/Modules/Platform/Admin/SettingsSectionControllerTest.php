<?php

use App\Models\User;
use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\MoneyValueRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Contracts\StoresMoneyValues;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\EmailSettings;
use App\Modules\Platform\Data\Settings\PaymentTermsSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Platform\Data\SettingsSection;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Role;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Modules\Platform\Fixtures\Ledger\LedgerSettings;

class AdminPanelMoneyStore implements StoresMoneyValues
{
    public function hasStoredMoneyValues(): bool
    {
        return true;
    }
}

/**
 * A user holding the Accounts role with its default commerce grant only.
 */
function accountsUser(): User
{
    $accounts = Role::factory()->template(DefaultRole::Accounts)->create();

    return userWithRole(grantPermissions($accounts, ['platform.commerce_settings.update']));
}

/**
 * The admin URL of a Platform settings section.
 */
function sectionUrl(string $section): string
{
    return route('admin.settings.edit', ['module' => 'platform', 'section' => $section]);
}

/**
 * The admin menu groups of a response, keyed by group key.
 *
 * @return array<string, array{key: string, label: string, items: list<array{key: string, label: string, href: string}>}>
 */
function adminMenu(TestResponse $response): array
{
    return collect($response->inertiaProps('adminNavigation'))->keyBy('key')->all();
}

it('shows a section with its values and the admin menu from the registry', function () {
    $response = $this->actingAs(adminUser())->get(sectionUrl('brand'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('platform/admin/settings/brand')
            ->where('section', [
                'key' => 'platform.brand',
                'label' => 'Brand',
                'description' => 'The name, logo and colours shown across the app and on documents.',
                'module' => 'platform',
                'slug' => 'brand',
                'confirmsPassword' => false,
            ])
            ->where('values.display_name', null));

    $menu = adminMenu($response);

    expect(array_key_first($menu))->toBe('general')
        ->and($menu['general']['items'])->toBe([
            ['key' => 'platform.brand', 'label' => 'Brand', 'href' => '/admin/platform/settings/brand', 'confirmsPassword' => false],
            ['key' => 'platform.business', 'label' => 'Business details', 'href' => '/admin/platform/settings/business', 'confirmsPassword' => false],
            ['key' => 'platform.regional', 'label' => 'Locale and formats', 'href' => '/admin/platform/settings/regional', 'confirmsPassword' => false],
            ['key' => 'platform.email', 'label' => 'Email', 'href' => '/admin/platform/settings/email', 'confirmsPassword' => false],
            ['key' => 'platform.documents', 'label' => 'Documents', 'href' => '/admin/platform/settings/documents', 'confirmsPassword' => false],
            ['key' => 'platform.custom_fields', 'label' => 'Custom fields', 'href' => '/admin/platform/custom-fields', 'confirmsPassword' => false],
        ])
        ->and($menu['modules']['items'])->toContain(['key' => 'platform.modules', 'label' => 'Modules', 'href' => '/admin/platform/modules', 'confirmsPassword' => false])
        ->and($menu['commerce']['items'])->toBe([
            ['key' => 'platform.tax', 'label' => 'Tax', 'href' => '/admin/platform/settings/tax', 'confirmsPassword' => false],
            ['key' => 'platform.numbering', 'label' => 'Numbering', 'href' => '/admin/platform/numbering', 'confirmsPassword' => false],
            ['key' => 'platform.payment_terms', 'label' => 'Payment terms', 'href' => '/admin/platform/settings/payment-terms', 'confirmsPassword' => true],
            ['key' => 'quotes.defaults', 'label' => 'Quotes', 'href' => '/admin/quotes/settings/defaults', 'confirmsPassword' => false],
            ['key' => 'billing.invoicing', 'label' => 'Invoices', 'href' => '/admin/billing/settings/invoicing', 'confirmsPassword' => false],
            ['key' => 'payments.online', 'label' => 'Online payments', 'href' => '/admin/payments/settings/online', 'confirmsPassword' => false],
            ['key' => 'payments.card_readers', 'label' => 'Card readers', 'href' => '/admin/payments/settings/card-readers', 'confirmsPassword' => false],
            ['key' => 'accounting.sync', 'label' => 'Accounting sync', 'href' => '/admin/accounting/settings/sync', 'confirmsPassword' => false],
        ]);
});

it('lists lead and booking pages under their own headings, not under sales', function () {
    $menu = adminMenu($this->actingAs(adminUser())->get(sectionUrl('brand'))->assertOk());

    expect(array_column($menu['leads']['items'], 'key'))->toContain('leads.sources', 'leads.assignment-rules')
        ->and(array_column($menu['scheduling']['items'], 'key'))->toContain('scheduling.technicians', 'scheduling.vehicles')
        ->and(array_column($menu['sales']['items'], 'key'))->toContain('pipelines.pipelines')
        ->not->toContain('leads.sources', 'scheduling.technicians');
});

it('opens every Platform section for the Owner', function (string $section, string $page) {
    $this->actingAs(userWithRole(DefaultRole::Owner))
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(sectionUrl($section))
        ->assertOk()
        ->assertInertia(fn (Assert $assert) => $assert->component($page));
})->with([
    ['brand', 'platform/admin/settings/brand'],
    ['business', 'platform/admin/settings/business'],
    ['regional', 'platform/admin/settings/regional'],
    ['email', 'platform/admin/settings/email'],
    ['tax', 'platform/admin/settings/tax'],
    ['payment-terms', 'platform/admin/settings/payment-terms'],
]);

it('refuses roles without the section permission with 403', function (DefaultRole $role, string $section) {
    $this->actingAs(userWithRole($role))
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(sectionUrl($section))
        ->assertForbidden();

    $this->put(sectionUrl($section), [])->assertForbidden();
})->with([
    'manager, brand' => [DefaultRole::Manager, 'brand'],
    'agent, tax' => [DefaultRole::Agent, 'tax'],
    'field technician, payment terms' => [DefaultRole::FieldTechnician, 'payment-terms'],
]);

it('lets Accounts edit the commerce sections but not the general ones', function () {
    $accounts = accountsUser();

    $menu = adminMenu($this->actingAs($accounts)->get(sectionUrl('tax'))->assertOk());

    expect($menu)->not->toHaveKey('general')
        ->and(array_column($menu['commerce']['items'], 'key'))->toBe(['platform.tax', 'platform.numbering', 'platform.payment_terms', 'quotes.defaults']);

    $this->actingAs($accounts)->get(sectionUrl('brand'))->assertForbidden();
});

it('sends guests to the sign-in page', function () {
    $this->get(sectionUrl('brand'))->assertRedirect(route('login'));
});

it('answers 404 for a section that is not registered', function () {
    $this->actingAs(userWithRole(DefaultRole::Owner))->get(sectionUrl('numbering'))->assertNotFound();
});

it('answers 404 for a section of a disabled module, even for the Owner', function () {
    registerFixtureModules();
    app(SettingsSectionRegistry::class)->add(new SettingsSection(
        key: 'ledger.posting', module: 'ledger', label: 'Posting', group: AdminGroup::Commerce,
        page: 'platform/admin/settings/tax', permission: 'platform.commerce_settings.update', settingsClass: LedgerSettings::class,
    ));
    $owner = userWithRole(DefaultRole::Owner);
    $url = route('admin.settings.edit', ['module' => 'ledger', 'section' => 'posting']);

    $this->actingAs($owner)->get($url)->assertOk();

    app(SetModuleEnabled::class)->handle(null, 'invoicing', false);
    app(SetModuleEnabled::class)->handle(null, 'ledger', false);

    $this->actingAs($owner)->get($url)->assertNotFound();
});

it('asks for the password before showing the payment terms', function () {
    $this->actingAs(adminUser())->get(sectionUrl('payment-terms'))
        ->assertRedirect(route('password.confirm'));
});

it('asks for the password before saving the payment terms and saves nothing', function () {
    $this->actingAs(adminUser())
        ->from(sectionUrl('payment-terms'))
        ->put(sectionUrl('payment-terms'), ['bank_details' => [['label' => 'Account', 'value' => '12345678']]])
        ->assertRedirect(route('password.confirm'));

    expect(app(Settings::class)->get(PaymentTermsSettings::class)->bank_details)->toBe([])
        ->and(AuditLog::query()->count())->toBe(0);
});

it('saves the payment terms after an expired confirmation is renewed without leaving the page', function () {
    $bankDetails = [['label' => 'Account', 'value' => '12345678']];

    $this->actingAs(adminUser())
        ->withSession(['auth.password_confirmed_at' => time() - config('auth.password_timeout') - 1])
        ->getJson(route('password.confirmation'))
        ->assertOk()
        ->assertJson(['confirmed' => false]);

    $this->postJson(route('password.confirm.store'), ['password' => 'password'])
        ->assertCreated();

    $this->put(sectionUrl('payment-terms'), ['bank_details' => $bankDetails])
        ->assertRedirect(sectionUrl('payment-terms'))
        ->assertSessionHasNoErrors();

    app(Settings::class)->forget();

    expect(app(Settings::class)->get(PaymentTermsSettings::class)->bank_details)->toBe($bankDetails);
});

it('shows the payment terms after a recent password confirmation', function () {
    $this->actingAs(adminUser())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(sectionUrl('payment-terms'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('section.confirmsPassword', true));
});

it('saves each section through UpdateSettings, audits it and flashes a toast', function (string $section, string $group, array $input, array $expected) {
    $admin = adminUser();

    $this->actingAs($admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->put(sectionUrl($section), $input)
        ->assertRedirect(sectionUrl($section))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'success');

    app(Settings::class)->forget();
    $saved = app(Settings::class)->get($group)->toArray();

    expect(array_intersect_key($saved, $expected))->toBe($expected)
        ->and(AuditLog::query()->where('event', UpdateSettings::AUDIT_EVENT)->sole()->actor_id)->toBe($admin->id);
})->with([
    'brand' => ['brand', BrandSettings::class, ['display_name' => 'Northwind'], ['display_name' => 'Northwind']],
    'business' => ['business', BusinessSettings::class,
        ['legal_name' => 'Northwind Pty Ltd', 'identifiers' => [['label' => 'Company number', 'value' => '0123', 'show_on_documents' => true]]],
        ['legal_name' => 'Northwind Pty Ltd', 'identifiers' => [['label' => 'Company number', 'value' => '0123', 'show_on_documents' => true]]],
    ],
    'regional' => ['regional', RegionalSettings::class,
        ['locale' => 'en-GB', 'timezone' => 'Europe/London', 'currency' => 'GBP', 'business_days' => [1, 2, 3, 4]],
        ['locale' => 'en-GB', 'timezone' => 'Europe/London', 'currency' => 'GBP', 'business_days' => [1, 2, 3, 4]],
    ],
    'email' => ['email', EmailSettings::class, ['reply_to' => 'office@example.com'], ['reply_to' => 'office@example.com']],
    'tax' => ['tax', TaxSettings::class,
        ['tax_label' => 'VAT', 'rates' => [
            ['key' => 'exempt', 'name' => 'No tax', 'percent' => '0.0000', 'archived' => false],
            ['key' => 'standard', 'name' => 'Standard', 'percent' => '20', 'archived' => false],
        ], 'default_rate_key' => 'standard'],
        ['tax_label' => 'VAT', 'rates' => [
            ['key' => 'exempt', 'name' => 'No tax', 'percent' => '0.0000', 'archived' => false],
            ['key' => 'standard', 'name' => 'Standard', 'percent' => '20.0000', 'archived' => false],
        ], 'default_rate_key' => 'standard'],
    ],
    'payment terms' => ['payment-terms', PaymentTermsSettings::class,
        ['due_days' => '30', 'bank_details' => [['label' => 'Account', 'value' => '12345678']]],
        ['due_days' => 30, 'bank_details' => [['label' => 'Account', 'value' => '12345678']]],
    ],
]);

it('returns validation errors per field and saves nothing', function () {
    $this->actingAs(adminUser())
        ->from(sectionUrl('brand'))
        ->put(sectionUrl('brand'), ['display_name' => str_repeat('a', 61)])
        ->assertRedirect(sectionUrl('brand'))
        ->assertSessionHasErrors(['display_name' => 'The display name field must not be greater than 60 characters.']);

    expect(AuditLog::query()->count())->toBe(0);
});

it('returns the settings guard error on the field it names', function () {
    $this->actingAs(adminUser())
        ->from(sectionUrl('tax'))
        ->put(sectionUrl('tax'), ['rates' => [['key' => 'exempt', 'name' => 'No tax', 'percent' => '5', 'archived' => false]]])
        ->assertSessionHasErrors(['rates.0.percent' => 'A tax rate\'s percentage cannot change: archive this rate and add a new one.']);

    expect(app(Settings::class)->get(TaxSettings::class)->rates[0]['percent'])->toBe('0.0000');
});

it('ignores fields the section does not edit, such as generated brand image paths', function () {
    $this->actingAs(adminUser())
        ->put(sectionUrl('brand'), ['display_name' => 'Northwind', 'logo_path' => 'brand/forged.png'])
        ->assertSessionHasNoErrors();

    app(Settings::class)->forget();
    $brand = app(Settings::class)->get(BrandSettings::class);

    expect($brand->display_name)->toBe('Northwind')
        ->and($brand->logo_path)->toBeNull();
});

it('marks the locked money fields on the regional and tax pages', function (string $section, bool $stored) {
    if ($stored) {
        app(MoneyValueRegistry::class)->register(AdminPanelMoneyStore::class);
    }

    $this->actingAs(adminUser())->get(sectionUrl($section))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('moneyValuesStored', $stored));
})->with([
    'regional, nothing stored' => ['regional', false],
    'regional, amounts stored' => ['regional', true],
    'tax, amounts stored' => ['tax', true],
]);

it('saves the brand colours and warns when a colour is hard to read', function () {
    $this->actingAs(adminUser())
        ->put(sectionUrl('brand'), ['primary_colour' => '#FFFF00', 'primary_colour_dark' => null, 'accent_colour' => '#2563EB'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'warning')
        ->assertInertiaFlash('toast.message', 'Brand settings saved, but some colours are hard to read as text: primary colour (1.01:1 on the light background).');

    app(Settings::class)->forget();

    expect(app(Settings::class)->get(BrandSettings::class)->primary_colour)->toBe('#FFFF00');
});

it('names nested fields readably in their errors', function () {
    $this->actingAs(adminUser())
        ->put(sectionUrl('tax'), ['rates' => [
            ['key' => 'exempt', 'name' => 'No tax', 'percent' => '0.0000', 'archived' => false],
            ['key' => 'luxury', 'name' => '', 'percent' => '15', 'archived' => false],
        ]])
        ->assertSessionHasErrors(['rates.1.name' => 'The name field is required.']);
});
