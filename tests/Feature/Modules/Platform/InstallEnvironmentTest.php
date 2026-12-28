<?php

use App\Modules\Platform\Queries\InstallEnvironment;
use Illuminate\Support\Facades\DB;

it('requires a production-ready setup in production', function () {
    app()->detectEnvironment(fn (): string => 'production');
    config([
        'app.url' => 'http://crm.example.test',
        'queue.default' => 'sync',
        'mail.default' => 'log',
    ]);

    expect(app(InstallEnvironment::class)->failures())->toContain(
        'APP_URL must be an https:// address in production.',
        'QUEUE_CONNECTION must not be [sync] in production; run a queue worker.',
        'MAIL_MAILER must be a real mailer in production, not [log].',
    );
});

it('refuses SQLite in production, and takes MySQL and MariaDB', function () {
    app()->detectEnvironment(fn (): string => 'production');
    $refusals = array_filter(app(InstallEnvironment::class)->failures(), fn (string $failure): bool => str_contains($failure, 'Production needs MySQL 8'));

    expect(array_values($refusals))->toBe(DB::getDriverName() === 'sqlite'
        ? ['Production needs MySQL 8 or MariaDB 10.11 (ADR-0010); the database driver is [sqlite].']
        : []);
});

it('does not apply the production checks outside production', function () {
    config(['app.url' => 'http://localhost', 'queue.default' => 'sync', 'mail.default' => 'log']);

    expect(app(InstallEnvironment::class)->failures())
        ->not->toContain('APP_URL must be an https:// address in production.')
        ->not->toContain('Production needs MySQL 8 or MariaDB 10.11 (ADR-0010); the database driver is [sqlite].');
});

it('requires an application key', function () {
    config(['app.key' => '']);

    expect(app(InstallEnvironment::class)->failures())->toContain('APP_KEY is not set; run `php artisan key:generate`.');
});

it('supports MySQL from 8.0 and MariaDB from 10.11', function (string $version, bool $supported) {
    expect(InstallEnvironment::supportsServer($version))->toBe($supported);
})->with([
    ['8.0.0', true],
    ['8.4.3-0ubuntu0.24.04.1', true],
    ['5.7.44-log', false],
    ['10.11.20-MariaDB-ubu2204', true],
    ['11.4.2-MariaDB', true],
    ['10.6.18-MariaDB-0ubuntu0.22.04.1', false],
]);
