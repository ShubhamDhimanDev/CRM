<?php

use App\Models\User;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Modules\Platform\Fixtures\Directory\DirectoryModule;
use Tests\Feature\Modules\Platform\Fixtures\Insights\InsightsModule;
use Tests\Feature\Modules\Platform\Fixtures\Invoicing\InvoicingModule;
use Tests\Feature\Modules\Platform\Fixtures\Ledger\LedgerModule;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * A new user holding the given role; a default role template is created when
 * it does not exist yet.
 */
function userWithRole(DefaultRole|Role $role): User
{
    if ($role instanceof DefaultRole) {
        $role = Role::query()->where('name', $role->value)->first()
            ?? Role::factory()->template($role)->create();
    }

    return User::factory()->create()->assignRole($role);
}

/**
 * A new user holding the Admin role with the Admin role's default grants
 * (Platform's permissions), stored without a sync run, so no audit row.
 */
function adminUser(): User
{
    $admin = Role::query()->where('name', DefaultRole::Admin->value)->first()
        ?? Role::factory()->template(DefaultRole::Admin)->create();

    $defaults = [];

    foreach (app(PermissionRegistry::class)->all() as $definition) {
        $defaults = [...$defaults, ...array_values(array_intersect_key($definition->defaultGrants(), [DefaultRole::Admin->value => true]))];
    }

    return userWithRole(grantPermissions($admin, $defaults));
}

/**
 * Grants a role the given stored permission names, creating missing ones.
 *
 * @param  list<string>  $permissions
 */
function grantPermissions(Role $role, array $permissions): Role
{
    foreach ($permissions as $name) {
        Permission::findOrCreate($name);
    }

    return $role->givePermissionTo($permissions);
}

/**
 * A new custom role granting the given stored permission names.
 *
 * @param  list<string>  $permissions
 * @param  array<string, mixed>  $attributes
 */
function roleWithPermissions(array $permissions, array $attributes = []): Role
{
    return grantPermissions(Role::factory()->create($attributes), $permissions);
}

/**
 * A new user holding a new custom role that grants the given stored permission names.
 *
 * @param  list<string>  $permissions
 */
function userWithPermissions(array $permissions): User
{
    return userWithRole(roleWithPermissions($permissions));
}

/**
 * Declares the permissions the delegation-limit tests hand out: "Export
 * reports" and "Void invoices" (unscoped) and "View deals" (scoped).
 */
function registerAccessTestPermissions(): void
{
    app(PermissionRegistry::class)->register(
        new PermissionDefinition('testing.report.export', 'Export reports', 'Export reports.', 'Reports'),
        new PermissionDefinition('testing.invoice.void', 'Void invoices', 'Void invoices.', 'Invoices'),
        new PermissionDefinition('testing.deal.view', 'View deals', 'See deals.', 'Deals', scoped: true),
    );
}

/**
 * Every role, grant and role assignment and the number of audit rows, to
 * prove a refused access change wrote nothing.
 *
 * @return array{roles: list<array<string, mixed>>, grants: list<array<string, mixed>>, assignments: list<array<string, mixed>>, audit_rows: int}
 */
function accessState(): array
{
    $rows = fn (string $table, array $order): array => DB::table($table)
        ->orderBy($order[0])
        ->orderBy($order[1])
        ->get()
        ->map(fn (object $row): array => (array) $row)
        ->values()
        ->all();

    return [
        'roles' => $rows('roles', ['id', 'id']),
        'grants' => $rows('role_has_permissions', ['role_id', 'permission_id']),
        'assignments' => $rows('model_has_roles', ['role_id', 'model_id']),
        'audit_rows' => AuditLog::query()->count(),
    ];
}

/**
 * Registers the fixture modules: Ledger (optional, on), Invoicing (optional,
 * on, hard on Ledger), Insights (optional, off, guarded on Ledger, events of
 * Invoicing) and Directory (core).
 */
function registerFixtureModules(): ModuleRegistry
{
    $modules = app(ModuleRegistry::class);
    $modules->register(LedgerModule::class, InvoicingModule::class, InsightsModule::class, DirectoryModule::class);

    return $modules;
}
