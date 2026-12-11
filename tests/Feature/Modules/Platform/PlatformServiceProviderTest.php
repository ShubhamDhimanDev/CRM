<?php

use App\Modules\Platform\Providers\PlatformServiceProvider;
use Illuminate\Database\Migrations\Migrator;

test('the Platform provider is loaded', function () {
    expect(app()->getProviders(PlatformServiceProvider::class))->not->toBeEmpty();
});

test('the Platform migrations folder is registered with the migrator', function () {
    $paths = array_map(
        fn (string $path): string|false => realpath($path),
        app(Migrator::class)->paths(),
    );

    expect($paths)->toContain(realpath(app_path('Modules/Platform/Database/Migrations')));
});
