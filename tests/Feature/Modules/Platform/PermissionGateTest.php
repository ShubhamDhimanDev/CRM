<?php

use App\Models\User;
use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\Role;
use Illuminate\Support\Facades\Gate;
use Tests\Feature\Modules\Platform\Fixtures\Ledger\Models\LedgerEntry;

/**
 * Declares and stores `testing.report.export`.
 */
function storeReportExportPermission(): Permission
{
    app(PermissionRegistry::class)->register(
        new PermissionDefinition('testing.report.export', 'Export reports', 'Download reports as CSV.', 'Reports'),
    );

    return Permission::factory()->create(['name' => 'testing.report.export']);
}

it('allows the Owner every ability', function (string $ability) {
    storeReportExportPermission();
    Gate::define('testing.close-books', fn (User $user): bool => false);

    expect(userWithRole(DefaultRole::Owner)->can($ability))->toBeTrue();
})->with([
    'a registered permission the role was not granted' => 'testing.report.export',
    'an ability whose own rule denies everyone' => 'testing.close-books',
    'an ability nothing defines' => 'testing.anything.at_all',
]);

it('does not allow a deactivated Owner anything', function () {
    storeReportExportPermission();
    $owner = User::factory()->deactivated()->create()->assignRole(Role::factory()->template(DefaultRole::Owner)->create());

    expect($owner->can('testing.report.export'))->toBeFalse();
});

it('allows a registered permission only to users whose role holds it', function () {
    $permission = storeReportExportPermission();
    $manager = Role::factory()->template(DefaultRole::Manager)->create();
    $manager->givePermissionTo($permission);

    expect(userWithRole($manager)->can('testing.report.export'))->toBeTrue()
        ->and(userWithRole(DefaultRole::Agent)->can('testing.report.export'))->toBeFalse();
});

it('grants nothing for a stored permission no module declares', function () {
    $role = Role::factory()->create();
    $role->givePermissionTo(Permission::factory()->create(['name' => 'retired.report.export']));

    expect(userWithRole($role)->can('retired.report.export'))->toBeFalse();
});

it('leaves abilities that are not registered permissions to their own rules', function () {
    Gate::define('testing.view-dashboard', fn (User $user): bool => $user->email === 'boss@example.test');

    expect(User::factory()->create(['email' => 'boss@example.test'])->can('testing.view-dashboard'))->toBeTrue()
        ->and(User::factory()->create()->can('testing.view-dashboard'))->toBeFalse();
});

/**
 * Registers the fixture modules, declares and stores `ledger.entry.view` and
 * defines a policy-style ability on Ledger's model that allows everyone.
 */
function ledgerAbilities(): Permission
{
    registerFixtureModules();
    app(PermissionRegistry::class)->register(
        new PermissionDefinition('ledger.entry.view', 'View entries', 'See ledger entries.', 'Entries'),
    );
    Gate::define('testing.void-entry', fn (User $user, LedgerEntry|string $entry): bool => true);

    return Permission::factory()->create(['name' => 'ledger.entry.view']);
}

it('denies the Owner the abilities of a disabled module', function (string $ability, array $arguments) {
    ledgerAbilities();
    $owner = userWithRole(DefaultRole::Owner);
    app(SetModuleEnabled::class)->handle(null, 'invoicing', false);
    $allowedWhileEnabled = $owner->can($ability, $arguments);

    app(SetModuleEnabled::class)->handle(null, 'ledger', false);

    expect($allowedWhileEnabled)->toBeTrue()
        ->and($owner->can($ability, $arguments))->toBeFalse();
})->with([
    'its registered permission' => ['ledger.entry.view', []],
    'a policy ability on its model' => ['testing.void-entry', [new LedgerEntry]],
    'a policy ability on its model class' => ['testing.void-entry', [LedgerEntry::class]],
]);

it('denies a disabled module\'s permission to a role that holds it', function () {
    $permission = ledgerAbilities();
    $role = Role::factory()->template(DefaultRole::Manager)->create();
    $role->givePermissionTo($permission);
    $manager = userWithRole($role);
    app(SetModuleEnabled::class)->handle(null, 'invoicing', false);

    app(SetModuleEnabled::class)->handle(null, 'ledger', false);

    expect($manager->can('ledger.entry.view'))->toBeFalse();
});

it('leaves abilities on classes outside every module to the next steps', function () {
    ledgerAbilities();
    Gate::define('testing.inspect-user', fn (User $user, User $subject): bool => false);
    $subject = User::factory()->create();

    expect(userWithRole(DefaultRole::Owner)->can('testing.inspect-user', $subject))->toBeTrue()
        ->and(userWithRole(DefaultRole::Agent)->can('testing.inspect-user', $subject))->toBeFalse();
});
