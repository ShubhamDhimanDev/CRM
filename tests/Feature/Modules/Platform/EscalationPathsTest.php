<?php

use App\Models\User;
use App\Modules\Platform\Actions\CreateRole;
use App\Modules\Platform\Actions\UpdateRolePermissions;
use App\Modules\Platform\Actions\UpdateUserRoles;
use App\Modules\Platform\Data\RoleData;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Permission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/*
 * End to end: the escalation paths of REV-0006 finding 1 are closed by the
 * delegation limits (DES-0003 amendment 2026-12-14, "Paths closed").
 */

beforeEach(function () {
    registerAccessTestPermissions();
    Permission::findOrCreate('testing.report.export');
    Permission::findOrCreate('testing.invoice.void');
    userWithRole(DefaultRole::Owner);
    adminUser();
});

it('stops a holder of platform.user.update from making an accomplice an Admin (REV-0006 probe a)', function () {
    $actor = userWithPermissions(['platform.user.view', 'platform.user.update']);
    $accomplice = User::factory()->create();
    $state = accessState();

    expect(fn () => app(UpdateUserRoles::class)->handle($actor, $accomplice, ['admin']))
        ->toThrow(AuthorizationException::class, 'Only an Owner may assign or remove the Admin role.');

    expect(accessState())->toBe($state)
        ->and($accomplice->fresh()->can('platform.role.update'))->toBeFalse();
});

it('stops a holder of platform.role.update from widening a role they hold (REV-0006 probe b)', function () {
    $role = roleWithPermissions(['platform.role.view', 'platform.role.update']);
    $actor = userWithRole($role);
    $state = accessState();

    expect(fn () => app(UpdateRolePermissions::class)->handle($actor, $role, ['testing.invoice.void' => true]))
        ->toThrow(AuthorizationException::class, 'You cannot change a role you hold.');

    expect(accessState())->toBe($state)
        ->and($actor->fresh()->can('testing.invoice.void'))->toBeFalse();
});

it('keeps a chain of accomplices within what the Owner handed out', function () {
    $owner = User::query()->role('owner')->sole();

    $delegateRole = app(CreateRole::class)->handle($owner, new RoleData('delegate', 'Delegate'));
    app(UpdateRolePermissions::class)->handle($owner, $delegateRole, [
        'platform.user.update' => true,
        'platform.role.update' => true,
        'testing.report.export' => true,
    ]);
    $delegate = User::factory()->create();
    app(UpdateUserRoles::class)->handle($owner, $delegate, ['delegate']);

    $billing = app(CreateRole::class)->handle($delegate, new RoleData('billing', 'Billing'));

    expect(fn () => app(UpdateRolePermissions::class)->handle($delegate, $billing, ['testing.invoice.void' => true]))
        ->toThrow(ValidationException::class, 'Not allowed: Void invoices.')
        ->and(fn () => app(UpdateRolePermissions::class)->handle($delegate, $billing, ['platform.user.update' => true]))
        ->toThrow(AuthorizationException::class, 'Only an Owner may grant or remove "Manage users".');

    app(UpdateRolePermissions::class)->handle($delegate, $billing, ['testing.report.export' => true]);
    $accomplice = User::factory()->create();
    app(UpdateUserRoles::class)->handle($delegate, $accomplice, ['billing']);

    $bystander = User::factory()->create();
    $state = accessState();

    expect(fn () => app(UpdateUserRoles::class)->handle($accomplice, $bystander, ['billing']))
        ->toThrow(AuthorizationException::class, 'You do not have permission to do this.')
        ->and(fn () => app(UpdateRolePermissions::class)->handle($accomplice, $billing, ['testing.report.export' => false]))
        ->toThrow(AuthorizationException::class, 'You do not have permission to do this.')
        ->and(fn () => app(CreateRole::class)->handle($accomplice, new RoleData('helper', 'Helper')))
        ->toThrow(AuthorizationException::class, 'You do not have permission to do this.')
        ->and(fn () => app(UpdateUserRoles::class)->handle($delegate, $accomplice, ['billing', 'admin']))
        ->toThrow(AuthorizationException::class, 'Only an Owner may assign or remove the Admin role.')
        ->and(fn () => app(UpdateUserRoles::class)->handle($delegate, $accomplice, ['billing', 'delegate']))
        ->toThrow(AuthorizationException::class, 'Only an Owner may assign or remove the Delegate role.');

    expect(accessState())->toBe($state)
        ->and($accomplice->fresh()->can('testing.report.export'))->toBeTrue()
        ->and($accomplice->fresh()->can('testing.invoice.void'))->toBeFalse()
        ->and($accomplice->fresh()->can('platform.user.update'))->toBeFalse();
});
