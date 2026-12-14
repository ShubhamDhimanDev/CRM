<?php

use App\Modules\Platform\Actions\UpdateRole;
use App\Modules\Platform\Data\RoleData;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

it('changes a role and records only the changed fields', function () {
    $admin = userWithRole(DefaultRole::Admin);
    $role = Role::factory()->create(['name' => 'sales_lead', 'label' => 'Sales lead', 'description' => 'Old.']);

    app(UpdateRole::class)->handle($admin, $role, new RoleData('senior_sales', 'Sales lead', 'Leads the sales floor.'));

    expect($role->fresh())
        ->name->toBe('senior_sales')
        ->description->toBe('Leads the sales floor.');

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.role.updated')
        ->actor_id->toBe($admin->id)
        ->subject_id->toBe($role->id)
        ->diff->toBe([
            'before' => ['name' => 'sales_lead', 'description' => 'Old.'],
            'after' => ['name' => 'senior_sales', 'description' => 'Leads the sales floor.'],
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

it('refuses to change the key of a system role, even for an Owner', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $admin = Role::factory()->template(DefaultRole::Admin)->create();

    expect(fn () => app(UpdateRole::class)->handle($owner, $admin, new RoleData('administrator', 'Admin')))
        ->toThrow(ValidationException::class);

    expect($admin->fresh()->name)->toBe('admin');
});

it('forbids anyone but an Owner from editing a system role', function () {
    $adminUser = userWithRole(DefaultRole::Admin);
    $adminRole = Role::findByName('admin');

    expect(fn () => app(UpdateRole::class)->handle($adminUser, $adminRole, new RoleData('admin', 'Boss')))
        ->toThrow(AuthorizationException::class);

    expect($adminRole->fresh()->label)->toBe('Admin')
        ->and(AuditLog::query()->exists())->toBeFalse();
});
