<?php

use App\Modules\Platform\Queries\InstallEnvironment;

it('requires a production-ready setup in production', function () {
    app()->detectEnvironment(fn (): string => 'production');
    config([
        'app.url' => 'http://crm.example.test',
        'queue.default' => 'sync',
        'mail.default' => 'log',
    ]);

    expect(app(InstallEnvironment::class)->failures())->toContain(
        'Production needs MySQL 8 (ADR-0007); the database driver is [sqlite].',
        'APP_URL must be an https:// address in production.',
        'QUEUE_CONNECTION must not be [sync] in production; run a queue worker.',
        'MAIL_MAILER must be a real mailer in production, not [log].',
    );
});

it('does not apply the production checks outside production', function () {
    config(['app.url' => 'http://localhost', 'queue.default' => 'sync', 'mail.default' => 'log']);

    expect(app(InstallEnvironment::class)->failures())
        ->not->toContain('APP_URL must be an https:// address in production.')
        ->not->toContain('Production needs MySQL 8 (ADR-0007); the database driver is [sqlite].');
});

it('requires an application key', function () {
    config(['app.key' => '']);

    expect(app(InstallEnvironment::class)->failures())->toContain('APP_KEY is not set; run `php artisan key:generate`.');
});
