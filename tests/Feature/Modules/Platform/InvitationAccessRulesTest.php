<?php

use App\Models\User;
use App\Modules\Platform\Actions\InviteUser;
use App\Modules\Platform\Actions\ResendInvitation;
use App\Modules\Platform\Actions\RevokeInvitation;
use App\Modules\Platform\Data\InvitationData;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Invitation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

/*
 * The shared access rules (DES-0003 amendment 2026-12-14, D1 and D8) on the
 * three invitation Actions. They are apart from `AccessRulesTest` because an
 * invitation always has a user as its inviter, so there is no null actor.
 */

beforeEach(function () {
    Notification::fake();
});

dataset('invitation actions', [
    'InviteUser' => function (): Closure {
        $role = anyRoleName();

        return fn (User $actor) => app(InviteUser::class)->handle($actor, new InvitationData('sam@example.com', roleNames: [$role]));
    },
    'ResendInvitation' => function (): Closure {
        $invitation = Invitation::factory()->withRoles([anyRoleName()])->create();

        return fn (User $actor) => app(ResendInvitation::class)->handle($actor, $invitation);
    },
    'RevokeInvitation' => function (): Closure {
        $invitation = Invitation::factory()->create();

        return fn (User $actor) => app(RevokeInvitation::class)->handle($actor, $invitation);
    },
]);

it('refuses a deactivated actor and one without platform.user.invite', function (Closure $prepare, Closure $makeActor, string $message) {
    $actor = $makeActor();
    $act = $prepare();
    $state = userAdminState();

    expect(fn () => $act($actor))->toThrow(AuthorizationException::class, $message);

    expect(userAdminState())->toBe($state);
    Notification::assertNothingSent();
})->with('invitation actions')->with([
    'a deactivated Owner' => [function (): User {
        $owner = userWithRole(DefaultRole::Owner);
        User::query()->whereKey($owner->id)->update(['deactivated_at' => now()]);

        return $owner;
    }, 'Your account is deactivated.'],
    'a holder of platform.user.update only' => [fn (): User => userWithPermissions(['platform.user.update']), 'You do not have permission to do this.'],
]);

it('takes the authorization lock as the first statement of its transaction', function (Closure $prepare) {
    $owner = userWithRole(DefaultRole::Owner);
    $act = $prepare();
    $log = [];
    Event::listen(TransactionBeginning::class, function () use (&$log): void {
        $log[] = 'begin';
    });
    DB::listen(function (QueryExecuted $query) use (&$log): void {
        $log[] = $query->sql;
    });

    $act($owner);

    expect($log[array_search('begin', $log, true) + 1])
        ->toStartWith(sqlInDialect('select "id" from "roles" where "name" = ? and "guard_name" = ?'));
})->with('invitation actions');
