<?php

use App\Modules\Platform\Actions\DeleteRole;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

it('deletes a role no user holds and records what it was', function () {
    $admin = adminUser();
    $role = Role::factory()->create(['name' => 'sales_lead', 'label' => 'Sales lead', 'description' => null]);
    $role->givePermissionTo(Permission::factory()->create(['name' => 'testing.deal.create']));
    Role::findByName('admin')->givePermissionTo('testing.deal.create');

    app(DeleteRole::class)->handle($admin, $role);

    expect(Role::query()->whereKey($role->id)->exists())->toBeFalse();

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.role.deleted')
        ->actor_id->toBe($admin->id)
        ->subject_type->toBe('platform.role')
        ->subject_id->toBe($role->id)
        ->diff->toBe([
            'before' => ['name' => 'sales_lead', 'label' => 'Sales lead', 'description' => null, 'permissions' => ['testing.deal.create']],
            'after' => [],
        ]);
});

it('refuses to delete a system role', function (DefaultRole $template) {
    $role = Role::factory()->template($template)->create();

    expect(fn () => app(DeleteRole::class)->handle(userWithRole(DefaultRole::Owner), $role))
        ->toThrow(ValidationException::class, 'A system role cannot be deleted.');

    expect(Role::query()->whereKey($role->id)->exists())->toBeTrue();
})->with([DefaultRole::Owner, DefaultRole::Admin]);

it('refuses to delete a role that a user still holds', function () {
    $role = Role::factory()->create();
    userWithRole($role);

    expect(fn () => app(DeleteRole::class)->handle(null, $role))
        ->toThrow(ValidationException::class, 'Remove this role from every user');

    expect(Role::query()->whereKey($role->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->exists())->toBeFalse();
});

it('forbids a non-Owner from deleting a privileged custom role', function () {
    $actor = adminUser();
    $role = roleWithPermissions(['platform.user.invite'], ['label' => 'Recruiter']);
    $state = accessState();

    expect(fn () => app(DeleteRole::class)->handle($actor, $role))
        ->toThrow(AuthorizationException::class, 'Only an Owner may change the Recruiter role.');

    expect(accessState())->toBe($state);
});

it('forbids a non-Owner from deleting a role beyond their own grants', function () {
    registerAccessTestPermissions();
    $actor = userWithPermissions(['platform.role.update', 'testing.report.export']);
    $role = roleWithPermissions(['testing.invoice.void']);
    $state = accessState();

    expect(fn () => app(DeleteRole::class)->handle($actor, $role))
        ->toThrow(AuthorizationException::class, 'You can only change roles whose permissions you hold yourself.');

    expect(accessState())->toBe($state);
});

it('lets an Owner delete a privileged custom role', function () {
    $role = roleWithPermissions(['platform.user.invite']);

    app(DeleteRole::class)->handle(userWithRole(DefaultRole::Owner), $role);

    expect(Role::query()->whereKey($role->id)->exists())->toBeFalse();
});
