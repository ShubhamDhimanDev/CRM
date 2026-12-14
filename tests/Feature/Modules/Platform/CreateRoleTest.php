<?php

use App\Modules\Platform\Actions\CreateRole;
use App\Modules\Platform\Data\RoleData;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Role;
use Illuminate\Validation\ValidationException;

it('creates a non-system role and records who created it', function () {
    $admin = adminUser();

    $role = app(CreateRole::class)->handle($admin, new RoleData('sales_lead', 'Sales lead', 'Leads the sales floor.'));

    expect($role->fresh())
        ->name->toBe('sales_lead')
        ->label->toBe('Sales lead')
        ->is_system->toBeFalse()
        ->guard_name->toBe('web');

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.role.created')
        ->actor_id->toBe($admin->id)
        ->subject_type->toBe('platform.role')
        ->subject_id->toBe($role->id)
        ->subject_label->toBe('Sales lead')
        ->diff->toBe(['before' => [], 'after' => ['name' => 'sales_lead', 'label' => 'Sales lead', 'description' => 'Leads the sales floor.']]);
});

it('rejects a malformed or taken role key', function (string $key) {
    Role::factory()->create(['name' => 'sales_lead']);

    expect(fn () => app(CreateRole::class)->handle(null, new RoleData($key, 'Sales')))
        ->toThrow(ValidationException::class);

    expect(Role::query()->count())->toBe(1)
        ->and(AuditLog::query()->exists())->toBeFalse();
})->with([
    'taken' => 'sales_lead',
    'upper case' => 'SalesLead',
    'spaces' => 'sales lead',
    'hyphen' => 'sales-lead',
    'empty' => '',
    'longer than 50 characters' => str_repeat('a', 51),
]);

it('rejects a label longer than its column', function () {
    expect(fn () => app(CreateRole::class)->handle(null, new RoleData('sales_lead', str_repeat('L', 101))))
        ->toThrow(ValidationException::class);
});

it('rejects a label another role uses in any letter case', function () {
    Role::factory()->create(['label' => 'Sales lead']);
    $state = accessState();

    expect(fn () => app(CreateRole::class)->handle(adminUser(), new RoleData('sales_lead', 'SALES LEAD')))
        ->toThrow(ValidationException::class, 'Another role already uses this label.');

    expect(Role::query()->where('name', 'sales_lead')->exists())->toBeFalse()
        ->and(AuditLog::query()->count())->toBe($state['audit_rows']);
});
