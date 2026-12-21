<?php

use App\Models\User;
use App\Modules\Platform\Actions\RevokeInvitation;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Invitation;
use App\Modules\Platform\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

it('revokes an open invitation and records it', function () {
    $admin = adminUser();
    $invitation = Invitation::factory()->invitedBy($admin)->create();

    app(RevokeInvitation::class)->handle($admin, $invitation);

    expect($invitation->refresh()->revoked_at)->not->toBeNull()
        ->and(AuditLog::query()->sole())
        ->event->toBe('platform.invitation.revoked')
        ->actor_id->toBe($admin->id)
        ->subject_id->toBe($invitation->id);
});

it('records nothing when the invitation is already revoked', function () {
    $admin = adminUser();
    $invitation = Invitation::factory()->revoked()->invitedBy($admin)->create();
    $before = userAdminState();

    app(RevokeInvitation::class)->handle($admin, $invitation);

    expect(userAdminState())->toBe($before);
});

it('refuses an accepted invitation', function () {
    $admin = adminUser();
    $invitation = Invitation::factory()->accepted()->invitedBy($admin)->create();
    $before = userAdminState();

    expect(fn () => app(RevokeInvitation::class)->handle($admin, $invitation))
        ->toThrow(ValidationException::class, 'This invitation has already been accepted.');

    expect(userAdminState())->toBe($before);
});

it('applies D2 and D3 to the invitation\'s roles (D6)', function (Closure $role, string $exception, string $message) {
    registerAccessTestPermissions();
    userWithRole(DefaultRole::Owner);
    $actor = userWithPermissions(['platform.user.invite', 'testing.report.export']);
    $invitation = Invitation::factory()->invitedBy(User::factory()->create())->withRoles([$role()->name])->create();
    $before = userAdminState();

    expect(fn () => app(RevokeInvitation::class)->handle($actor, $invitation))
        ->toThrow($exception, $message);

    expect(userAdminState())->toBe($before);
})->with([
    'a privileged role' => [fn (): Role => Role::factory()->template(DefaultRole::Admin)->create(), AuthorizationException::class, 'Only an Owner may assign or remove the Admin role.'],
    'a role beyond the actor\'s grants' => [fn (): Role => roleWithPermissions(['testing.invoice.void'], ['label' => 'Billing']), ValidationException::class, 'Not allowed: Billing.'],
]);

it('ignores roles deleted since the invitation was sent', function () {
    $actor = userWithPermissions(['platform.user.invite']);
    $invitation = Invitation::factory()->invitedBy($actor)->withRoles(['ghost'])->create();

    app(RevokeInvitation::class)->handle($actor, $invitation);

    expect($invitation->refresh()->isRevoked())->toBeTrue();
});
