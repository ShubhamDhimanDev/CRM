<?php

use App\Modules\Platform\Actions\RefreshAuthorization;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('forgets the permission cache and bumps the authorization version only after commit', function () {
    $permissionCacheKey = config('permission.cache.key');
    Cache::forever($permissionCacheKey, 'stale permission map');
    $insideTransaction = [];

    DB::transaction(function () use (&$insideTransaction, $permissionCacheKey): void {
        app(RefreshAuthorization::class)->handle();

        $insideTransaction = [Cache::get($permissionCacheKey), app(RefreshAuthorization::class)->version()];
    });

    expect($insideTransaction)->toBe(['stale permission map', 0])
        ->and(Cache::has($permissionCacheKey))->toBeFalse()
        ->and(app(RefreshAuthorization::class)->version())->toBe(1);
});

it('bumps the authorization version on every change', function () {
    app(RefreshAuthorization::class)->handle();
    app(RefreshAuthorization::class)->handle();

    expect(app(RefreshAuthorization::class)->version())->toBe(2);
});

it('leaves the cache and the version alone when the transaction rolls back', function () {
    $permissionCacheKey = config('permission.cache.key');
    Cache::forever($permissionCacheKey, 'current permission map');

    try {
        DB::transaction(function (): void {
            app(RefreshAuthorization::class)->handle();

            throw new RuntimeException('Role change failed.');
        });
    } catch (RuntimeException) {
        //
    }

    expect(Cache::get($permissionCacheKey))->toBe('current permission map')
        ->and(app(RefreshAuthorization::class)->version())->toBe(0);
});
