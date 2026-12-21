<?php

use App\Models\User;
use App\Modules\Platform\Actions\InviteUser;
use App\Modules\Platform\Data\InvitationData;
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

it('invites a person with roles and teams, stores only the token hash and emails the link', function () {
    $this->freezeSecond();
    $admin = adminUser();
    $agent = Role::factory()->template(DefaultRole::Agent)->create();
    $north = Team::factory()->create();
    $south = Team::factory()->create();
    $north->members()->attach($admin);
    $south->members()->attach($admin);

    $invitation = app(InviteUser::class)->handle($admin, new InvitationData(
        email: '  Sam.Lee@Example.com ',
        name: 'Sam Lee',
        roleNames: [$agent->name],
        teamIds: [$south->id, $north->id],
        primaryTeamId: $south->id,
    ));

    $token = invitationTokenSentTo('sam.lee@example.com');

    expect($invitation->refresh())
        ->email->toBe('sam.lee@example.com')
        ->name->toBe('Sam Lee')
        ->role_names->toBe(['agent'])
        ->team_ids->toBe([min($north->id, $south->id), max($north->id, $south->id)])
        ->primary_team_id->toBe($south->id)
        ->invited_by->toBe($admin->id)
        ->token_hash->toBe(hash('sha256', $token))
        ->and($invitation->expires_at->toDateTimeString())->toBe(now()->addDays(7)->toDateTimeString())
        ->and(strlen($token))->toBe(40);

    Notification::assertSentOnDemand(
        InvitationNotification::class,
        fn (InvitationNotification $notification): bool => $notification->acceptUrl() === route('platform.invitations.show', $token)
            && $notification->queue === 'notifications',
    );

    expect(AuditLog::query()->sole())
        ->event->toBe('platform.invitation.sent')
        ->actor_id->toBe($admin->id)
        ->subject_type->toBe('platform.invitation')
        ->subject_id->toBe($invitation->id)
        ->and(AuditLog::query()->sole()->diff['after'])->toMatchArray([
            'email' => 'sam.lee@example.com',
            'roles' => ['agent'],
            'primary_team_id' => $south->id,
        ]);
});

it('refuses an email that belongs to a user or to an open invitation', function (Closure $takeEmail, string $message) {
    $admin = adminUser();
    $takeEmail($admin);
    $data = new InvitationData('Taken@Example.com', roleNames: [anyRoleName()]);
    $state = userAdminState();

    expect(fn () => app(InviteUser::class)->handle($admin, $data))
        ->toThrow(ValidationException::class, $message);

    expect(userAdminState())->toBe($state);
    Notification::assertNothingSent();
})->with([
    'a user, in another case' => [fn (User $admin) => User::factory()->create(['email' => 'taken@example.com']), 'A user with this email already exists.'],
    'an open invitation, even expired' => [fn (User $admin) => Invitation::factory()->expired()->invitedBy($admin)->create(['email' => 'taken@example.com']), 'This email already has an open invitation. Resend or revoke it instead.'],
]);

it('invites again after the previous invitation was revoked', function () {
    $admin = adminUser();
    Invitation::factory()->revoked()->invitedBy($admin)->create(['email' => 'sam@example.com']);

    app(InviteUser::class)->handle($admin, new InvitationData('sam@example.com', roleNames: [anyRoleName()]));

    expect(Invitation::query()->where('email', 'sam@example.com')->count())->toBe(2);
});

it('refuses roles and teams that cannot be given', function (Closure $data, string $message) {
    $admin = adminUser();
    $data = $data();
    $state = userAdminState();

    expect(fn () => app(InviteUser::class)->handle($admin, $data))
        ->toThrow(ValidationException::class, $message);

    expect(userAdminState())->toBe($state);
})->with([
    'an unknown role' => [fn () => new InvitationData('sam@example.com', roleNames: ['ghost']), 'These roles do not exist: ghost.'],
    'an archived team' => [function () {
        $team = Team::factory()->archived()->create(['name' => 'Old branch']);

        return new InvitationData('sam@example.com', roleNames: [anyRoleName()], teamIds: [$team->id], primaryTeamId: $team->id);
    }, 'Users cannot join an archived team: Old branch.'],
    'a primary team outside the teams' => [function () {
        $team = Team::factory()->create();

        return new InvitationData('sam@example.com', roleNames: [anyRoleName()], teamIds: [$team->id], primaryTeamId: Team::factory()->create()->id);
    }, 'The primary team must be one of the user\'s teams.'],
]);

it('forbids a non-Owner from inviting with a privileged role (D2, D6)', function (Closure $makeActor, Closure $makeRole) {
    userWithRole(DefaultRole::Owner);
    $actor = $makeActor();
    $role = $makeRole();
    $state = userAdminState();

    expect(fn () => app(InviteUser::class)->handle($actor, new InvitationData('sam@example.com', roleNames: [$role->name])))
        ->toThrow(AuthorizationException::class, "Only an Owner may assign or remove the {$role->label} role.");

    expect(userAdminState())->toBe($state);
    Notification::assertNothingSent();
})->with([
    'an Admin' => fn () => adminUser(),
    'a custom role with platform.user.invite' => fn () => userWithPermissions(['platform.user.invite']),
])->with([
    'admin' => fn (): Role => Role::query()->where('name', 'admin')->first() ?? Role::factory()->template(DefaultRole::Admin)->create(),
    'owner' => fn (): Role => Role::query()->where('name', 'owner')->first() ?? Role::factory()->template(DefaultRole::Owner)->create(),
    'a role granting platform.user.invite' => fn (): Role => roleWithPermissions(['platform.user.invite'], ['label' => 'Recruiter']),
]);

it('forbids a non-Owner from inviting with a role beyond their own grants (D3, D6)', function () {
    registerAccessTestPermissions();
    $actor = userWithPermissions(['platform.user.invite', 'testing.report.export']);
    $role = roleWithPermissions(['testing.invoice.void'], ['label' => 'Billing']);
    $state = userAdminState();

    expect(fn () => app(InviteUser::class)->handle($actor, new InvitationData('sam@example.com', roleNames: [$role->name])))
        ->toThrow(ValidationException::class, 'You can only assign roles whose permissions you hold yourself. Not allowed: Billing.');

    expect(userAdminState())->toBe($state);
});

it('lets a non-Owner invite with roles within their grants', function () {
    registerAccessTestPermissions();
    $actor = userWithPermissions(['platform.user.invite', 'testing.report.export', 'testing.deal.view.team']);
    $role = roleWithPermissions(['testing.report.export', 'testing.deal.view.own']);

    $invitation = app(InviteUser::class)->handle($actor, new InvitationData('sam@example.com', roleNames: [$role->name]));

    expect($invitation->role_names)->toBe([$role->name]);
});

it('lets an Owner invite an Admin', function () {
    $owner = userWithRole(DefaultRole::Owner);
    Role::factory()->template(DefaultRole::Admin)->create();

    $invitation = app(InviteUser::class)->handle($owner, new InvitationData('sam@example.com', roleNames: ['admin']));

    expect($invitation->role_names)->toBe(['admin']);
});

it('refuses an actor without platform.user.invite or with a deactivated account (D1, D8)', function (Closure $makeActor, string $message) {
    $actor = $makeActor();
    $data = new InvitationData('sam@example.com', roleNames: [anyRoleName()]);
    $state = userAdminState();

    expect(fn () => app(InviteUser::class)->handle($actor, $data))
        ->toThrow(AuthorizationException::class, $message);

    expect(userAdminState())->toBe($state);
})->with([
    'without the permission' => [fn () => userWithPermissions(['platform.user.update']), 'You do not have permission to do this.'],
    'a deactivated Owner' => [function () {
        $owner = userWithRole(DefaultRole::Owner);
        $owner->forceFill(['deactivated_at' => now()])->save();

        return $owner;
    }, 'Your account is deactivated.'],
]);

it('emails the invitation only once the outermost transaction commits', function () {
    $admin = adminUser();

    DB::transaction(function () use ($admin): void {
        app(AccessRules::class)->lock();
        app(InviteUser::class)->handle($admin, new InvitationData(email: 'sam@example.com', roleNames: [anyRoleName()]));

        Notification::assertNothingSent();
    });

    Notification::assertSentOnDemandTimes(InvitationNotification::class, 1);
});

it('emails nothing when an outer transaction rolls back', function () {
    $admin = adminUser();
    $data = new InvitationData(email: 'sam@example.com', roleNames: [anyRoleName()]);
    $before = userAdminState();

    expect(fn () => DB::transaction(function () use ($admin, $data): void {
        app(AccessRules::class)->lock();
        app(InviteUser::class)->handle($admin, $data);

        throw new RuntimeException('Rolled back.');
    }))->toThrow(RuntimeException::class, 'Rolled back.');

    expect(userAdminState())->toBe($before);
    Notification::assertNothingSent();
});

it('needs at least one role', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $state = userAdminState();

    expect(fn () => app(InviteUser::class)->handle($owner, new InvitationData('sam@example.com')))
        ->toThrow(ValidationException::class, 'Choose at least one role.');

    expect(userAdminState())->toBe($state);
    Notification::assertNothingSent();
});

it('lets a non-Owner invite only into their own teams and sub-teams (D9)', function () {
    $actor = userWithPermissions(['platform.user.invite']);
    $region = Team::factory()->create();
    $branch = Team::factory()->create(['parent_id' => $region->id]);
    $crew = Team::factory()->create(['parent_id' => $branch->id]);
    $other = Team::factory()->create(['name' => 'Other branch']);
    $branch->members()->attach($actor);
    $role = anyRoleName();
    $invite = fn (string $email, Team $team) => app(InviteUser::class)
        ->handle($actor, new InvitationData($email, roleNames: [$role], teamIds: [$team->id], primaryTeamId: $team->id));

    expect($invite('a@example.com', $branch)->team_ids)->toBe([$branch->id])
        ->and($invite('b@example.com', $crew)->team_ids)->toBe([$crew->id]);

    $state = userAdminState();

    expect(fn () => $invite('c@example.com', $other))
        ->toThrow(ValidationException::class, 'You can only invite people into your own teams. Not allowed: Other branch.')
        ->and(fn () => $invite('c@example.com', $region))->toThrow(ValidationException::class)
        ->and(userAdminState())->toBe($state);
});

it('lets an Owner invite into any team', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $team = Team::factory()->create();

    $invitation = app(InviteUser::class)->handle($owner, new InvitationData('sam@example.com', roleNames: [anyRoleName()], teamIds: [$team->id], primaryTeamId: $team->id));

    expect($invitation->team_ids)->toBe([$team->id]);
});
