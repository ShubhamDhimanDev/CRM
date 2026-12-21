<?php

use App\Models\User;
use App\Modules\Platform\Actions\ResendInvitation;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Invitation;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\Notifications\InvitationNotification;
use App\Modules\Platform\Policies\AccessRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Notification::fake();
});

it('sends a new link with a new expiry, kills the old one and makes the resender the inviter', function () {
    $this->freezeSecond();
    $firstInviter = adminUser();
    $resender = userWithRole(DefaultRole::Owner);
    $invitation = Invitation::factory()->expired()->invitedBy($firstInviter)->withRoles([anyRoleName()])->withToken('old-token')->create(['email' => 'sam@example.com']);
    $oldExpiry = $invitation->expires_at;

    app(ResendInvitation::class)->handle($resender, $invitation);

    $token = invitationTokenSentTo('sam@example.com');

    expect($invitation->refresh())
        ->invited_by->toBe($resender->id)
        ->token_hash->toBe(hash('sha256', $token))
        ->token_hash->not->toBe(hash('sha256', 'old-token'))
        ->and($invitation->expires_at->toDateTimeString())->toBe(now()->addDays(7)->toDateTimeString());

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.invitation.resent')
        ->actor_id->toBe($resender->id)
        ->subject_id->toBe($invitation->id)
        ->diff->toBe([
            'before' => ['invited_by' => $firstInviter->id, 'expires_at' => $oldExpiry->toJSON()],
            'after' => ['invited_by' => $resender->id, 'expires_at' => $invitation->expires_at->toJSON()],
        ]);
});

it('refuses an accepted or revoked invitation', function (string $state, string $message) {
    $admin = adminUser();
    $invitation = Invitation::factory()->{$state}()->invitedBy($admin)->create();
    $before = userAdminState();

    expect(fn () => app(ResendInvitation::class)->handle($admin, $invitation))
        ->toThrow(ValidationException::class, $message);

    expect(userAdminState())->toBe($before);
    Notification::assertNothingSent();
})->with([
    'accepted' => ['accepted', 'This invitation has already been accepted.'],
    'revoked' => ['revoked', 'This invitation has been revoked.'],
]);

it('refuses when a role or team of the invitation can no longer be given', function (Closure $invitation, string $message) {
    $admin = adminUser();
    $invitation = $invitation($admin);
    $before = userAdminState();

    expect(fn () => app(ResendInvitation::class)->handle($admin, $invitation))
        ->toThrow(ValidationException::class, $message);

    expect(userAdminState())->toBe($before);
})->with([
    'a deleted role' => [fn (User $admin) => Invitation::factory()->invitedBy($admin)->withRoles(['ghost'])->create(), 'These roles do not exist: ghost.'],
    'a team outside the actor\'s own teams (D9)' => [fn (User $admin) => Invitation::factory()->withRoles([anyRoleName()])->withTeams([Team::factory()->create(['name' => 'Other branch'])])->create(), 'You can only invite people into your own teams. Not allowed: Other branch.'],
    'no role, sent before roles were required' => [fn (User $admin) => Invitation::factory()->invitedBy($admin)->create(), 'This invitation has no role. Revoke it and invite the person again with a role.'],
    'an archived team' => [fn (User $admin) => Invitation::factory()->invitedBy($admin)->withRoles([anyRoleName()])->withTeams([Team::factory()->archived()->create(['name' => 'Old branch'])])->create(), 'Users cannot join an archived team: Old branch.'],
    'an email that now has a user' => [function (User $admin) {
        User::factory()->create(['email' => 'sam@example.com']);

        return Invitation::factory()->invitedBy($admin)->withRoles([anyRoleName()])->create(['email' => 'sam@example.com']);
    }, 'A user with this email already exists.'],
]);

it('applies D2 and D3 to the invitation\'s roles (D6)', function (Closure $role, string $exception, string $message) {
    registerAccessTestPermissions();
    userWithRole(DefaultRole::Owner);
    $actor = userWithPermissions(['platform.user.invite', 'testing.report.export']);
    $invitation = Invitation::factory()->invitedBy(User::factory()->create())->withRoles([$role()->name])->create();
    $before = userAdminState();

    expect(fn () => app(ResendInvitation::class)->handle($actor, $invitation))
        ->toThrow($exception, $message);

    expect(userAdminState())->toBe($before);
})->with([
    'a privileged role' => [fn (): Role => Role::factory()->template(DefaultRole::Admin)->create(), AuthorizationException::class, 'Only an Owner may assign or remove the Admin role.'],
    'a role beyond the actor\'s grants' => [fn (): Role => roleWithPermissions(['testing.invoice.void'], ['label' => 'Billing']), ValidationException::class, 'Not allowed: Billing.'],
]);

it('emails the new link only once the outermost transaction commits', function () {
    $admin = adminUser();
    $invitation = Invitation::factory()->invitedBy($admin)->withRoles([anyRoleName()])->create(['email' => 'sam@example.com']);

    DB::transaction(function () use ($admin, $invitation): void {
        app(AccessRules::class)->lock();
        app(ResendInvitation::class)->handle($admin, $invitation);

        Notification::assertNothingSent();
    });

    Notification::assertSentOnDemandTimes(InvitationNotification::class, 1);
});

it('emails nothing when an outer transaction rolls back', function () {
    $admin = adminUser();
    $invitation = Invitation::factory()->invitedBy($admin)->withRoles([anyRoleName()])->create(['email' => 'sam@example.com']);
    $before = userAdminState();

    expect(fn () => DB::transaction(function () use ($admin, $invitation): void {
        app(AccessRules::class)->lock();
        app(ResendInvitation::class)->handle($admin, $invitation);

        throw new RuntimeException('Rolled back.');
    }))->toThrow(RuntimeException::class, 'Rolled back.');

    expect(userAdminState())->toBe($before);
    Notification::assertNothingSent();
});
