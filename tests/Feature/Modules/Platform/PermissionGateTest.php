<?php

use App\Models\User;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\Role;
use Illuminate\Support\Facades\Gate;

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
