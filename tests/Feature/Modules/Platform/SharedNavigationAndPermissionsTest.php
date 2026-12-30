<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Modules\Platform\Actions\RefreshAuthorization;
use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\NavigationArea;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\Role;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

const DASHBOARD_GROUP = ['label' => null, 'items' => [['key' => 'platform.dashboard', 'label' => 'Dashboard', 'href' => '/dashboard', 'icon' => 'layout-grid']]];

/** Real modules' items: the Owner passes every permission, so they show. */
const BOARD_LINK = ['key' => 'pipelines.board', 'label' => 'Board', 'href' => '/pipelines', 'icon' => 'kanban'];

const DEALS_LINK = ['key' => 'pipelines.deals', 'label' => 'Deals', 'href' => '/deals', 'icon' => 'handshake'];

const CHATS_LINK = ['key' => 'communications.chats', 'label' => 'Chats', 'href' => '/chats', 'icon' => 'message-square'];

const QUOTES_LINK = ['key' => 'quotes.quotes', 'label' => 'Quotes', 'href' => '/quotes', 'icon' => 'file-text'];

const BILLING_LINK = ['key' => 'billing.invoices', 'label' => 'Invoices', 'href' => '/invoices', 'icon' => 'receipt'];

const CREDIT_NOTES_LINK = ['key' => 'billing.credit_notes', 'label' => 'Credit notes', 'href' => '/credit-notes', 'icon' => 'receipt-text'];

const CONTACTS_LINK = ['key' => 'contacts.contacts', 'label' => 'Contacts', 'href' => '/contacts', 'icon' => 'contact'];

const COMPANIES_LINK = ['key' => 'contacts.companies', 'label' => 'Companies', 'href' => '/companies', 'icon' => 'building-2'];

const SERVICE_REMINDERS_LINK = ['key' => 'scheduling.service-reminders', 'label' => 'Service reminders', 'href' => '/scheduling/service-reminders', 'icon' => 'calendar-clock'];

const CATALOGUE_LINK = ['key' => 'catalogue.items', 'label' => 'Catalogue', 'href' => '/catalogue', 'icon' => 'package'];

const TASKS_LINK = ['key' => 'activities.tasks', 'label' => 'Tasks', 'href' => '/tasks', 'icon' => 'list-checks'];

const REPORTS_LINK = ['key' => 'reporting.reports', 'label' => 'Reports', 'href' => '/reports', 'icon' => 'chart-column'];

const CALENDAR_LINK = ['key' => 'scheduling.calendar', 'label' => 'Calendar', 'href' => '/scheduling/calendar', 'icon' => 'calendar-days'];

const DISPATCH_LINK = ['key' => 'scheduling.dispatch', 'label' => 'Dispatch', 'href' => '/scheduling/dispatch', 'icon' => 'route'];

const MY_JOBS_LINK = ['key' => 'scheduling.my-jobs', 'label' => 'My jobs', 'href' => '/scheduling/my-jobs', 'icon' => 'calendar-check'];

const USER_MENU = [['key' => 'platform.settings', 'label' => 'Settings', 'href' => '/settings/profile', 'icon' => 'settings']];

const ENTRIES_LINK = ['key' => 'ledger.entries', 'label' => 'Entries', 'href' => '/testing/entries', 'icon' => 'book'];

const INVOICES_LINK = ['key' => 'invoicing.invoices', 'label' => 'Invoices', 'href' => '/testing/invoices', 'icon' => 'receipt'];

beforeEach(function () {
    registerFixtureModules();

    app(PermissionRegistry::class)->register(
        new PermissionDefinition('ledger.entry.view', 'View entries', 'See ledger entries.', 'Entries'),
        new PermissionDefinition('ledger.settings.update', 'Edit ledger settings', 'Change ledger settings.', 'Settings'),
        new PermissionDefinition('invoicing.invoice.view', 'View invoices', 'See invoices.', 'Invoices'),
    );

    foreach (['ledger.entry.view', 'ledger.settings.update', 'invoicing.invoice.view', 'retired.report.export'] as $name) {
        Permission::factory()->create(['name' => $name]);
    }

    Route::middleware(['web', 'auth', 'module:ledger'])->group(function (): void {
        Route::get('/testing/entries', fn (): string => 'Entries')->name('testing.entries');
        Route::get('/testing/ledger-settings', fn (): string => 'Ledger settings')->name('testing.ledger_settings');
    });
    Route::middleware(['web', 'auth', 'module:invoicing'])->get('/testing/invoices', fn (): string => 'Invoices')->name('testing.invoices');
    Route::middleware(['web', 'auth', 'module:insights'])->get('/testing/reports', fn (): string => 'Reports')->name('testing.reports');
    app('router')->getRoutes()->refreshNameLookups();

    app(NavigationRegistry::class)->add(
        new NavigationItem(key: 'invoicing.invoices', label: 'Invoices', route: 'testing.invoices', icon: 'receipt', module: 'invoicing', group: 'Finance', order: 20),
        new NavigationItem(key: 'ledger.entries', label: 'Entries', route: 'testing.entries', icon: 'book', module: 'ledger', permission: 'ledger.entry.view', group: 'Finance', order: 10),
        new NavigationItem(key: 'insights.reports', label: 'Reports', route: 'testing.reports', icon: 'chart-bar', module: 'insights', group: 'Reports'),
        new NavigationItem(key: 'ledger.settings', label: 'Ledger', route: 'testing.ledger_settings', icon: 'settings', module: 'ledger', permission: 'ledger.settings.update', area: NavigationArea::Admin),
    );
});

/**
 * A manager holding the given permissions, plus a permission no module declares.
 *
 * @param  list<string>  $permissions
 */
function managerWith(array $permissions): User
{
    $role = Role::factory()->template(DefaultRole::Manager)->create();
    $role->givePermissionTo([...$permissions, 'retired.report.export']);

    return userWithRole($role);
}

/**
 * An Inertia visit (not the first page load) to the dashboard.
 *
 * @param  list<string>  $loadedOnceProps  Once-prop keys the client already holds
 */
function inertiaVisit(User $user, array $loadedOnceProps = []): TestResponse
{
    return test()->actingAs($user)->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Except-Once-Props' => implode(',', $loadedOnceProps),
    ])->get(route('dashboard'));
}

it('shares the menus the user may open', function () {
    $manager = managerWith(['ledger.entry.view']);

    $this->actingAs($manager)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('navigation', [
            'main' => [DASHBOARD_GROUP, ['label' => 'Finance', 'items' => [ENTRIES_LINK, INVOICES_LINK]]],
            'user' => USER_MENU,
            'hasAdmin' => false,
        ]));
});

it('leaves out items whose permission the user lacks', function () {
    $this->actingAs(managerWith([]))->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('navigation.main', [
            DASHBOARD_GROUP,
            ['label' => 'Finance', 'items' => [INVOICES_LINK]],
        ]));
});

it('leaves out items of disabled modules, even for the Owner', function () {
    app(SetModuleEnabled::class)->handle(null, 'invoicing', false);

    $this->actingAs(userWithRole(DefaultRole::Owner))->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigation.main', [
                ['label' => null, 'items' => [...DASHBOARD_GROUP['items'], BOARD_LINK, DEALS_LINK, CHATS_LINK, QUOTES_LINK, CALENDAR_LINK, DISPATCH_LINK, BILLING_LINK, CREDIT_NOTES_LINK, MY_JOBS_LINK, CONTACTS_LINK, COMPANIES_LINK, SERVICE_REMINDERS_LINK, CATALOGUE_LINK, TASKS_LINK, REPORTS_LINK]],
                ['label' => 'Finance', 'items' => [ENTRIES_LINK]],
            ])
            ->where('navigation.hasAdmin', true)
            ->where('modules', fn (Collection $modules): bool => array_values(array_intersect($modules->all(), ['platform', 'ledger', 'invoicing', 'insights', 'directory'])) === ['platform', 'ledger', 'directory']));
});

it('shares no navigation, modules or permissions with guests', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('navigation')
            ->missing('modules')
            ->missing('auth.permissions')
            ->where('auth.user', null));
});

it('shares the user\'s declared permission names as a once prop keyed by user and authorization version', function () {
    $manager = managerWith(['ledger.entry.view', 'invoicing.invoice.view']);

    $page = inertiaVisit($manager)->assertOk()->json();

    expect($page['props']['auth']['permissions'])->toBe(['invoicing.invoice.view', 'ledger.entry.view'])
        ->and($page['onceProps'])->toBe([
            "auth.permissions.{$manager->id}.0" => ['prop' => 'auth.permissions', 'expiresAt' => null],
        ]);
});

it('shares every declared permission of the enabled modules with the Owner', function () {
    app(SetModuleEnabled::class)->handle(null, 'invoicing', false);
    $owner = userWithRole(DefaultRole::Owner);

    $permissions = inertiaVisit($owner)->json('props.auth.permissions');

    expect($permissions)->toContain('ledger.entry.view', 'ledger.settings.update', 'platform.module.update')
        ->not->toContain('invoicing.invoice.view', 'retired.report.export');
});

it('does not send the permission names again while the client holds the current key', function () {
    $manager = managerWith(['ledger.entry.view']);

    $page = inertiaVisit($manager, ["auth.permissions.{$manager->id}.0"])->assertOk()->json();

    expect($page['props']['auth'])->not->toHaveKey('permissions')
        ->and($page['onceProps'])->toHaveKey("auth.permissions.{$manager->id}.0");
});

it('sends fresh permission names after a module is switched off', function () {
    $manager = managerWith(['ledger.entry.view', 'invoicing.invoice.view']);
    $staleKey = "auth.permissions.{$manager->id}.0";

    app(SetModuleEnabled::class)->handle(null, 'invoicing', false);
    $page = inertiaVisit($manager, [$staleKey])->assertOk()->json();

    expect(app(RefreshAuthorization::class)->version())->toBe(1)
        ->and($page['props']['auth']['permissions'])->toBe(['ledger.entry.view'])
        ->and(array_keys($page['onceProps']))->toBe(["auth.permissions.{$manager->id}.1"]);
});
