<?php

use App\Modules\Platform\Actions\UpdateRole;
use App\Modules\Platform\Data\RoleData;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

it('changes a role\'s label and description and records only the changed fields', function () {
    $admin = adminUser();
    $role = Role::factory()->create(['name' => 'sales_lead', 'label' => 'Sales lead', 'description' => 'Old.']);

    app(UpdateRole::class)->handle($admin, $role, new RoleData('sales_lead', 'Senior sales', 'Leads the sales floor.'));

    expect($role->fresh())
        ->name->toBe('sales_lead')
        ->label->toBe('Senior sales')
        ->description->toBe('Leads the sales floor.');

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.role.updated')
        ->actor_id->toBe($admin->id)
        ->subject_id->toBe($role->id)
        ->diff->toBe([
            'before' => ['label' => 'Sales lead', 'description' => 'Old.'],
            'after' => ['label' => 'Senior sales', 'description' => 'Leads the sales floor.'],
        ]);
});

it('records nothing when nothing changes', function () {
    $role = Role::factory()->create(['name' => 'sales_lead', 'label' => 'Sales lead', 'description' => null]);

    app(UpdateRole::class)->handle(null, $role, new RoleData('sales_lead', 'Sales lead'));

    expect(AuditLog::query()->exists())->toBeFalse();
});

it('lets an Owner relabel a system role', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $admin = Role::factory()->template(DefaultRole::Admin)->create();

    app(UpdateRole::class)->handle($owner, $admin, new RoleData('admin', 'Office admin', $admin->description));

    expect($admin->fresh()->label)->toBe('Office admin');
});

it('refuses to change the key of any role, even for an Owner', function (Closure $makeRole) {
    $owner = userWithRole(DefaultRole::Owner);
    $role = $makeRole();
    $state = accessState();

    expect(fn () => app(UpdateRole::class)->handle($owner, $role, new RoleData('renamed', $role->label)))
        ->toThrow(ValidationException::class, 'The key of a role cannot be changed.');

    expect(accessState())->toBe($state);
})->with([
    'a system role' => fn () => Role::factory()->template(DefaultRole::Admin)->create(),
    'a custom role' => fn () => Role::factory()->create(['name' => 'sales_lead']),
]);

it('rejects a label another role uses in any letter case', function () {
    Role::factory()->create(['label' => 'Sales lead']);
    $role = Role::factory()->create(['label' => 'Closer']);
    $state = accessState();

    expect(fn () => app(UpdateRole::class)->handle(adminUser(), $role, new RoleData($role->name, 'sales LEAD')))
        ->toThrow(ValidationException::class, 'Another role already uses this label.');

    expect($role->fresh()->label)->toBe('Closer')
        ->and(AuditLog::query()->count())->toBe($state['audit_rows']);
});

it('forbids a non-Owner from relabelling the Admin role or a privileged custom role', function (Closure $makeRole) {
    $actor = userWithPermissions(['platform.role.update']);
    $role = $makeRole();
    $state = accessState();

    expect(fn () => app(UpdateRole::class)->handle($actor, $role, new RoleData($role->name, 'Boss')))
        ->toThrow(AuthorizationException::class, "Only an Owner may change the {$role->label} role.");

    expect(accessState())->toBe($state);
})->with([
    'the Admin role' => fn () => Role::factory()->template(DefaultRole::Admin)->create(),
    'a role granting platform.user.update' => fn () => roleWithPermissions(['platform.user.update'], ['label' => 'People ops']),
]);

it('forbids a non-Owner from relabelling a role beyond their own grants', function () {
    registerAccessTestPermissions();
    $actor = userWithPermissions(['platform.role.update', 'testing.report.export']);
    $role = roleWithPermissions(['testing.invoice.void'], ['label' => 'Billing']);
    $state = accessState();

    expect(fn () => app(UpdateRole::class)->handle($actor, $role, new RoleData($role->name, 'Finance')))
        ->toThrow(AuthorizationException::class, 'You can only change roles whose permissions you hold yourself.');

    expect(accessState())->toBe($state);
});

it('forbids a non-Owner from relabelling a role they hold', function () {
    $role = roleWithPermissions(['platform.role.update'], ['label' => 'Role manager']);
    $actor = userWithRole($role);
    $state = accessState();

    expect(fn () => app(UpdateRole::class)->handle($actor, $role, new RoleData($role->name, 'Chief')))
        ->toThrow(AuthorizationException::class, 'You cannot change a role you hold.');

    expect(accessState())->toBe($state);
});
