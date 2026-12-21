<?php

use App\Models\User;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Queries\PermissionHolders;

test('holders are the active users with a role granting the permission, plus active Owners', function () {
    $holder = userWithPermissions(['testing.report.export']);
    $owner = userWithRole(DefaultRole::Owner);
    $deactivatedHolder = userWithPermissions(['testing.report.export']);
    $deactivatedHolder->forceFill(['deactivated_at' => now()])->save();
    $deactivatedOwner = userWithRole(DefaultRole::Owner);
    $deactivatedOwner->forceFill(['deactivated_at' => now()])->save();
    userWithPermissions(['testing.invoice.void']);
    User::factory()->create();
    registerAccessTestPermissions();

    $holders = app(PermissionHolders::class)->activeUsersWith('testing.report.export');

    expect($holders->pluck('id')->all())->toBe([$holder->id, $owner->id]);
});

test('any scope of a scoped permission counts', function () {
    registerAccessTestPermissions();
    $ownScope = userWithPermissions(['testing.deal.view.own']);
    $allScope = userWithPermissions(['testing.deal.view.all']);

    $holders = app(PermissionHolders::class)->activeUsersWith('testing.deal.view');

    expect($holders->pluck('id')->all())->toBe([$ownScope->id, $allScope->id]);
});

test('a grant made a moment ago counts at once', function () {
    $user = User::factory()->create();
    expect(app(PermissionHolders::class)->activeUsersWith('testing.report.export'))->toBeEmpty();

    $user->assignRole(roleWithPermissions(['testing.report.export']));

    expect(app(PermissionHolders::class)->activeUsersWith('testing.report.export')->pluck('id')->all())->toBe([$user->id]);
});
